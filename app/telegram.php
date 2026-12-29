<?php
declare(strict_types=1);

/**
 * riahgh — Telegram product upload bot & approval pipeline.
 *
 * Staff/owner sends product details + photos to the Telegram bot. Each chat has
 * one draft; /done moves the draft into the review pipeline (status "pending").
 * Admins approve or reject submissions in Studio Admin -> Product Pipeline (or
 * with the Approve / Reject buttons in the Telegram notification).
 *
 * Bot settings are stored in the settings table (key: telegram); submissions
 * live in the settings table (key: product_submissions).
 */

const TELEGRAM_API_BASE           = 'https://api.telegram.org';
const TELEGRAM_MAX_IMAGES         = 6;
const TELEGRAM_MAX_IMAGE_BYTES    = 5 * 1024 * 1024;
const TELEGRAM_PIPELINE_SETTING   = 'product_submissions';
const TELEGRAM_PIPELINE_STATUSES  = ['draft', 'pending', 'approved', 'rejected'];

/* ------------------------------------------------------------------ */
/*  Configuration                                                     */
/* ------------------------------------------------------------------ */
function telegram_defaults(): array
{
    return [
        'enabled'        => false,
        'bot_token'      => '',
        'admin_chat_ids' => '',
        'webhook_secret' => '',
    ];
}

function telegram_config(): array
{
    $cfg = telegram_defaults();
    if (function_exists('db_get_setting')) {
        $saved = db_get_setting('telegram', []);
        if (is_array($saved)) {
            $cfg = array_merge($cfg, $saved);
        }
    }
    return $cfg;
}

function telegram_save_config(array $data): bool
{
    $cfg = array_merge(telegram_defaults(), telegram_config(), $data);
    return function_exists('db_set_setting') ? db_set_setting('telegram', $cfg) : false;
}

function telegram_bot_token(): string
{
    return trim((string) (telegram_config()['bot_token'] ?? ''));
}

function telegram_is_configured(): bool
{
    return telegram_bot_token() !== '';
}

function telegram_enabled(): bool
{
    return !empty(telegram_config()['enabled']) && telegram_is_configured();
}

function telegram_webhook_secret(): string
{
    return trim((string) (telegram_config()['webhook_secret'] ?? ''));
}

/**
 * @return list<string>
 */
function telegram_parse_chat_ids(string $raw): array
{
    $parts = preg_split('/[\s,;]+/', trim($raw)) ?: [];
    $out   = [];
    foreach ($parts as $part) {
        $part = trim($part);
        if ($part !== '' && preg_match('/^-?\d+$/', $part)) {
            $out[] = $part;
        }
    }
    return array_values(array_unique($out));
}

/**
 * @return list<string>
 */
function telegram_admin_chat_ids(): array
{
    $saved = telegram_config()['admin_chat_ids'] ?? '';
    if (is_array($saved)) {
        $saved = implode(',', $saved);
    }
    return telegram_parse_chat_ids((string) $saved);
}

function telegram_is_admin_chat(string|int $chatId): bool
{
    return in_array((string) $chatId, telegram_admin_chat_ids(), true);
}

function telegram_key_hint(string $key): string
{
    $key = trim($key);
    if ($key === '') {
        return '';
    }
    if (strlen($key) <= 12) {
        return 'Saved';
    }
    return substr($key, 0, 6) . '...' . substr($key, -4);
}

function telegram_absolute_url(string $path): string
{
    $path = trim($path);
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $host = (string) (preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?: 'localhost');
    return ($https ? 'https' : 'http') . '://' . $host . '/' . ltrim($path, '/');
}

/**
 * Base path the storefront is served from ('' at domain root, '/sub' in a folder).
 */
function telegram_store_base(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    if (preg_match('#^(.*?)/(?:admin|deploy)/#', $script, $m)) {
        return rtrim($m[1], '/');
    }
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    return ($dir === '' || $dir === '.' || $dir === '/') ? '' : $dir;
}

function telegram_storefront_url(string $path = ''): string
{
    $base = telegram_store_base();
    $rel  = ltrim($path, '/');
    if ($rel === '') {
        return telegram_absolute_url($base === '' ? '' : $base . '/');
    }
    return telegram_absolute_url(($base === '' ? '' : $base . '/') . $rel);
}

function telegram_webhook_url(?string $storePath = null): string
{
    if ($storePath === null) {
        $base = telegram_store_base();
        $storePath = ($base === '' ? '' : $base . '/') . 'telegram-webhook.php';
    }
    return telegram_absolute_url($storePath);
}

/* ------------------------------------------------------------------ */
/*  Logging & HTTP helpers                                            */
/* ------------------------------------------------------------------ */
function telegram_log(array $entry): void
{
    $dir = RIAGH_ROOT . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $entry['at'] = date('c');
    $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($line !== false) {
        @file_put_contents($dir . '/telegram.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}

function telegram_curl_json(string $url, ?array $jsonBody = null, int $timeout = 20, int $connectTimeout = 8): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'http' => 0, 'result' => null, 'error' => 'PHP cURL extension is not enabled.'];
    }
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => $connectTimeout,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 2,
    ];
    if ($jsonBody !== null) {
        $payload = json_encode($jsonBody === [] ? new stdClass() : $jsonBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $opts[CURLOPT_POST]       = true;
        $opts[CURLOPT_POSTFIELDS] = $payload === false ? '{}' : $payload;
        $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
    }
    curl_setopt_array($ch, $opts);
    $raw  = curl_exec($ch);
    $err  = curl_error($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($decoded)) {
        return ['ok' => false, 'http' => $http, 'result' => null, 'error' => $err !== '' ? $err : 'Invalid response from Telegram.'];
    }
    if (empty($decoded['ok'])) {
        return [
            'ok'     => false,
            'http'   => $http,
            'result' => $decoded,
            'error'  => (string) ($decoded['description'] ?? 'Telegram API error.'),
        ];
    }
    return ['ok' => true, 'http' => $http, 'result' => $decoded['result'] ?? null, 'error' => ''];
}

function telegram_api(string $method, array $params = [], int $timeout = 20): array
{
    $token = telegram_bot_token();
    if ($token === '') {
        return ['ok' => false, 'http' => 0, 'result' => null, 'error' => 'Telegram bot token is not configured.'];
    }
    $url = TELEGRAM_API_BASE . '/bot' . $token . '/' . $method;
    $res = telegram_curl_json($url, $params, $timeout);
    if (!$res['ok'] && $res['error'] !== '') {
        telegram_log(['action' => 'api', 'method' => $method, 'ok' => false, 'http' => $res['http'], 'error' => $res['error']]);
    }
    return $res;
}

function telegram_send_message(string|int $chatId, string $text, ?array $replyMarkup = null, ?int $replyToMessageId = null): array
{
    $params = [
        'chat_id'                  => (string) $chatId,
        'text'                     => $text,
        'disable_web_page_preview' => true,
    ];
    if ($replyMarkup !== null) {
        $params['reply_markup'] = $replyMarkup;
    }
    if ($replyToMessageId !== null && $replyToMessageId > 0) {
        $params['reply_to_message_id'] = $replyToMessageId;
        $params['allow_sending_without_reply'] = true;
    }
    return telegram_api('sendMessage', $params);
}

function telegram_edit_message_text(string|int $chatId, int $messageId, string $text, ?array $replyMarkup = null): array
{
    $params = [
        'chat_id'                  => (string) $chatId,
        'message_id'               => $messageId,
        'text'                     => $text,
        'disable_web_page_preview' => true,
    ];
    if ($replyMarkup !== null) {
        $params['reply_markup'] = $replyMarkup;
    }
    return telegram_api('editMessageText', $params);
}

function telegram_answer_callback_query(string $callbackId, string $text = '', bool $showAlert = false): array
{
    return telegram_api('answerCallbackQuery', [
        'callback_query_id' => $callbackId,
        'text'              => $text,
        'show_alert'        => $showAlert,
    ]);
}

function telegram_get_me(): array
{
    return telegram_api('getMe', []);
}

function telegram_get_webhook_info(): array
{
    return telegram_api('getWebhookInfo', []);
}

function telegram_set_webhook(string $url): array
{
    $secret = telegram_webhook_secret();
    if ($secret === '') {
        $secret = bin2hex(random_bytes(24));
        telegram_save_config(['webhook_secret' => $secret]);
    }
    return telegram_api('setWebhook', [
        'url'             => $url,
        'secret_token'    => $secret,
        'allowed_updates' => ['message', 'callback_query'],
    ]);
}

function telegram_delete_webhook(): array
{
    return telegram_api('deleteWebhook', ['drop_pending_updates' => false]);
}

/**
 * Send a plain text message to every configured admin chat.
 *
 * @return array{sent:int,failed:int}
 */
function telegram_notify_admins(string $text, ?array $replyMarkup = null): array
{
    $sent   = 0;
    $failed = 0;
    if (!telegram_is_configured()) {
        return ['sent' => 0, 'failed' => 0];
    }
    foreach (telegram_admin_chat_ids() as $chatId) {
        $res = telegram_send_message($chatId, $text, $replyMarkup);
        if ($res['ok']) {
            $sent++;
        } else {
            $failed++;
        }
    }
    return ['sent' => $sent, 'failed' => $failed];
}

/**
 * Download a Telegram file (photo) to a local temporary file.
 *
 * @return array{ok:bool,path:string,mime:string,size:int,error:string}
 */
function telegram_download_file(string $fileId): array
{
    $token = telegram_bot_token();
    if ($token === '') {
        return ['ok' => false, 'path' => '', 'mime' => '', 'size' => 0, 'error' => 'Bot token is not configured.'];
    }
    $info = telegram_api('getFile', ['file_id' => $fileId]);
    if (!$info['ok']) {
        return ['ok' => false, 'path' => '', 'mime' => '', 'size' => 0, 'error' => (string) $info['error']];
    }
    $filePath = (string) ($info['result']['file_path'] ?? '');
    if ($filePath === '' || str_contains($filePath, '..')) {
        return ['ok' => false, 'path' => '', 'mime' => '', 'size' => 0, 'error' => 'Telegram did not return a file path.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'path' => '', 'mime' => '', 'size' => 0, 'error' => 'PHP cURL extension is not enabled.'];
    }
    $tmp = tempnam(sys_get_temp_dir(), 'riaghtg-');
    if ($tmp === false) {
        return ['ok' => false, 'path' => '', 'mime' => '', 'size' => 0, 'error' => 'Could not create a temporary file.'];
    }
    $fh = fopen($tmp, 'wb');
    if ($fh === false) {
        @unlink($tmp);
        return ['ok' => false, 'path' => '', 'mime' => '', 'size' => 0, 'error' => 'Could not open a temporary file.'];
    }
    $ch = curl_init(TELEGRAM_API_BASE . '/file/bot' . $token . '/' . $filePath);
    curl_setopt_array($ch, [
        CURLOPT_FILE           => $fh,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 2,
        CURLOPT_FAILONERROR    => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => 40,
    ]);
    curl_exec($ch);
    $err  = curl_error($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fh);

    if ($http !== 200 || !is_file($tmp)) {
        @unlink($tmp);
        return ['ok' => false, 'path' => '', 'mime' => '', 'size' => 0, 'error' => $err !== '' ? $err : 'Telegram file download failed.'];
    }
    $size = (int) (filesize($tmp) ?: 0);
    $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
    $mime  = $finfo ? (string) $finfo->file($tmp) : (string) (function_exists('mime_content_type') ? mime_content_type($tmp) : '');
    return ['ok' => true, 'path' => $tmp, 'mime' => $mime, 'size' => $size, 'error' => ''];
}

/* ------------------------------------------------------------------ */
/*  Pipeline storage (settings key: product_submissions)              */
/* ------------------------------------------------------------------ */
function pipeline_all(): array
{
    $rows = db_get_setting(TELEGRAM_PIPELINE_SETTING, []);
    if (!is_array($rows)) {
        return [];
    }
    return array_values(array_filter($rows, 'is_array'));
}

/**
 * Run a read-modify-write cycle against the submissions list under a file lock.
 * The callback signature is: function (array &$subs, bool &$changed): mixed.
 */
function pipeline_mutate(callable $fn): mixed
{
    $dir = RIAGH_ROOT . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $fh = @fopen($dir . '/telegram-pipeline.lock', 'c+');
    if ($fh === false) {
        $subs    = pipeline_all();
        $changed = false;
        $result  = $fn($subs, $changed);
        if ($changed) {
            db_set_setting(TELEGRAM_PIPELINE_SETTING, array_values($subs));
        }
        return $result;
    }
    @flock($fh, LOCK_EX);
    try {
        $subs    = pipeline_all();
        $changed = false;
        $result  = $fn($subs, $changed);
        if ($changed) {
            db_set_setting(TELEGRAM_PIPELINE_SETTING, array_values($subs));
        }
        return $result;
    } finally {
        @flock($fh, LOCK_UN);
        @fclose($fh);
    }
}

function pipeline_find(string $id): ?array
{
    foreach (pipeline_all() as $sub) {
        if ((string) ($sub['id'] ?? '') === $id) {
            return $sub;
        }
    }
    return null;
}

function pipeline_pending_count(): int
{
    $count = 0;
    foreach (pipeline_all() as $sub) {
        if (($sub['status'] ?? '') === 'pending') {
            $count++;
        }
    }
    return $count;
}

function pipeline_generate_id(array $subs): string
{
    $existing = array_column($subs, 'id');
    do {
        $id = 'PS-' . strtoupper(bin2hex(random_bytes(3)));
    } while (in_array($id, $existing, true));
    return $id;
}

function pipeline_status_label(string $status): string
{
    return match ($status) {
        'draft'    => 'Draft',
        'pending'  => 'Pending approval',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        default    => ucfirst($status),
    };
}

/* ------------------------------------------------------------------ */
/*  Product field normalisation                                       */
/* ------------------------------------------------------------------ */
/**
 * Ensure a string is valid UTF-8 so it cannot break json_encode / DB storage.
 */
function telegram_clean_utf8(string $value): string
{
    if ($value === '') {
        return '';
    }
    if (preg_match('//u', $value) !== 1) {
        $fixed = null;
        if (function_exists('mb_convert_encoding')) {
            $clean = @mb_convert_encoding($value, 'UTF-8', 'UTF-8');
            if (is_string($clean)) {
                $fixed = $clean;
            }
        }
        if ($fixed === null && function_exists('iconv')) {
            $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
            if (is_string($clean)) {
                $fixed = $clean;
            }
        }
        $value = $fixed ?? (string) preg_replace('/[\x80-\xFF]/', '', $value);
    }
    // Strip 4-byte characters (mostly emoji) so product text also fits utf8mb3 columns.
    $stripped = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $value);
    return is_string($stripped) ? $stripped : $value;
}

function telegram_slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}

/**
 * @return list<array{slug:string,name:string}>
 */
function telegram_collections(): array
{
    $out = [];
    try {
        foreach (json_read('collections.json') as $c) {
            $slug = trim((string) ($c['slug'] ?? ''));
            if ($slug !== '') {
                $out[] = ['slug' => $slug, 'name' => trim((string) ($c['name'] ?? $slug))];
            }
        }
    } catch (Throwable $e) {
        $out = [
            ['slug' => 'wellness', 'name' => 'Wellness'],
            ['slug' => 'weight-management', 'name' => 'Weight Management'],
            ['slug' => 'feminine', 'name' => 'Feminine Products'],
            ['slug' => 'supplements', 'name' => 'Supplements'],
        ];
    }
    return $out;
}

function telegram_default_collection_slug(): string
{
    $cols = telegram_collections();
    return $cols[0]['slug'] ?? 'wellness';
}

function telegram_parse_bool(mixed $value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value) || is_float($value)) {
        return $value != 0;
    }
    $s = strtolower(trim((string) $value));
    return in_array($s, ['1', 'true', 'yes', 'y', 'on', 'featured', 'bundle'], true);
}

function telegram_parse_money(mixed $value): ?float
{
    if (is_int($value) || is_float($value)) {
        return (float) $value;
    }
    $s = (string) preg_replace('/[^0-9.\-]/', '', (string) $value);
    $s = str_replace(',', '', (string) $s);
    if ($s === '' || !is_numeric($s)) {
        return null;
    }
    return (float) $s;
}

/**
 * @return list<string>
 */
function telegram_normalize_collections(mixed $value): array
{
    $available = telegram_collections();
    $map       = [];
    foreach ($available as $c) {
        $slug = (string) $c['slug'];
        $name = (string) $c['name'];
        $map[strtolower($slug)]            = $slug;
        $map[telegram_slugify($slug)]      = $slug;
        $map[strtolower($name)]            = $slug;
        $map[telegram_slugify($name)]      = $slug;
    }
    $tokens = is_array($value) ? $value : (preg_split('/[,;]+/', (string) $value) ?: []);
    $out    = [];
    foreach ($tokens as $token) {
        $token = trim((string) $token);
        if ($token === '') {
            continue;
        }
        $k1 = strtolower($token);
        $k2 = telegram_slugify($token);
        if (isset($map[$k1])) {
            $out[] = $map[$k1];
        } elseif (isset($map[$k2])) {
            $out[] = $map[$k2];
        }
    }
    return array_values(array_unique($out));
}

function pipeline_blank_product(): array
{
    return [
        'slug'              => '',
        'name'              => '',
        'short_name'        => '',
        'subtitle'          => '',
        'price'             => 0.0,
        'compare_at_price'  => null,
        'badge'             => '',
        'category'          => 'Wellness',
        'collections'       => [],
        'featured'          => false,
        'is_bundle'         => false,
        'size'              => '',
        'short_description' => '',
        'description'       => '',
        'benefits'          => '',
        'how_to_use'        => '',
        'ingredients'       => '',
        'allergens'         => '',
        'important'         => '',
    ];
}

/**
 * Merge raw product fields (from the bot parser or an admin form) into an
 * existing product array. Only keys present in $raw are changed.
 */
function pipeline_normalize_product_fields(array $raw, array $existing = []): array
{
    $product = array_merge(pipeline_blank_product(), $existing);
    $textLimits = [
        'name'              => 180,
        'short_name'        => 120,
        'subtitle'          => 240,
        'badge'             => 80,
        'category'          => 80,
        'size'              => 180,
        'short_description' => 1200,
        'description'       => 12000,
        'benefits'          => 4000,
        'how_to_use'        => 4000,
        'ingredients'       => 4000,
        'allergens'         => 2000,
        'important'         => 4000,
    ];
    foreach ($textLimits as $key => $max) {
        if (array_key_exists($key, $raw)) {
            $val = trim(telegram_clean_utf8((string) $raw[$key]));
            if (function_exists('mb_substr')) {
                $val = mb_substr($val, 0, $max);
            } else {
                $val = substr($val, 0, $max);
            }
            $product[$key] = $val;
        }
    }
    foreach ($product as $key => $val) {
        if (is_string($val) && $key !== 'slug') {
            $product[$key] = telegram_clean_utf8($val);
        }
    }
    if (array_key_exists('slug', $raw)) {
        $product['slug'] = telegram_slugify((string) $raw['slug']);
    }
    if (array_key_exists('price', $raw)) {
        $price = telegram_parse_money($raw['price']);
        if ($price !== null) {
            $product['price'] = max(0.0, round($price, 2));
        }
    }
    if (array_key_exists('compare_at_price', $raw)) {
        $rawCompare = $raw['compare_at_price'];
        if ($rawCompare === null || trim((string) $rawCompare) === '') {
            $product['compare_at_price'] = null;
        } else {
            $compare = telegram_parse_money($rawCompare);
            $product['compare_at_price'] = ($compare !== null && $compare > 0) ? round($compare, 2) : null;
        }
    }
    if (array_key_exists('collections', $raw)) {
        $product['collections'] = telegram_normalize_collections($raw['collections']);
    }
    if (array_key_exists('featured', $raw)) {
        $product['featured'] = telegram_parse_bool($raw['featured']);
    }
    if (array_key_exists('is_bundle', $raw)) {
        $product['is_bundle'] = telegram_parse_bool($raw['is_bundle']);
    }
    if (empty($product['category'])) {
        $product['category'] = 'Wellness';
    }
    if (empty($product['collections']) || !is_array($product['collections'])) {
        $product['collections'] = [telegram_default_collection_slug()];
    }
    return $product;
}

/**
 * Parse a plain-text product details message:
 *
 *   Name: Moringa Glow
 *   Price: 120
 *   Description: ...
 *   Benefits:
 *   - ...
 *
 * Returns ['fields' => partial product fields, 'recognized' => int].
 */
function telegram_parse_product_details(string $text): array
{
    $aliases = [
        'name'              => 'name',
        'product'           => 'name',
        'product name'      => 'name',
        'title'             => 'name',
        'short name'        => 'short_name',
        'subtitle'          => 'subtitle',
        'tagline'           => 'subtitle',
        'price'             => 'price',
        'amount'            => 'price',
        'compare price'     => 'compare_at_price',
        'compare at price'  => 'compare_at_price',
        'compare_at_price'  => 'compare_at_price',
        'old price'         => 'compare_at_price',
        'original price'    => 'compare_at_price',
        'slug'              => 'slug',
        'badge'             => 'badge',
        'category'          => 'category',
        'collections'       => 'collections',
        'collection'        => 'collections',
        'size'              => 'size',
        'pack size'         => 'size',
        'pack'              => 'size',
        'short description' => 'short_description',
        'summary'           => 'short_description',
        'description'       => 'description',
        'full description'  => 'description',
        'details'           => 'description',
        'benefits'          => 'benefits',
        'key benefits'      => 'benefits',
        'how to use'        => 'how_to_use',
        'usage'             => 'how_to_use',
        'directions'        => 'how_to_use',
        'ingredients'       => 'ingredients',
        'contents'          => 'ingredients',
        'key ingredients'   => 'ingredients',
        'allergens'         => 'allergens',
        'dietary info'      => 'allergens',
        'important'         => 'important',
        'important information' => 'important',
        'caution'           => 'important',
        'storage'           => 'important',
        'storage & caution' => 'important',
        'featured'          => 'featured',
        'bundle'            => 'is_bundle',
        'is bundle'         => 'is_bundle',
        'is_bundle'         => 'is_bundle',
    ];
    $multiline = ['description', 'benefits', 'how_to_use', 'ingredients', 'allergens', 'important', 'short_description'];
    $collected = [];
    $current   = null;
    $lines     = preg_split('/\R/', $text) ?: [];
    foreach ($lines as $line) {
        $matchedKey = null;
        if (preg_match('/^\s*([A-Za-z][A-Za-z0-9 _\/&-]{0,28}?)\s*[:=]\s*(.*)$/', $line, $m)) {
            $candidate = strtolower(trim((string) preg_replace('/\s+/', ' ', $m[1])));
            if (isset($aliases[$candidate])) {
                $matchedKey = $aliases[$candidate];
                $value      = trim($m[2]);
                if ($value !== '') {
                    $collected[$matchedKey] = isset($collected[$matchedKey]) && $collected[$matchedKey] !== ''
                        ? $collected[$matchedKey] . "\n" . $value
                        : $value;
                } elseif (!isset($collected[$matchedKey])) {
                    $collected[$matchedKey] = '';
                }
                $current = $matchedKey;
                continue;
            }
        }
        if ($current !== null) {
            if (in_array($current, $multiline, true)) {
                $rawLine = trim($line);
                if ($collected[$current] === '') {
                    if ($rawLine !== '') {
                        $collected[$current] = $rawLine;
                    }
                } else {
                    // Keep blank lines so paragraph breaks survive into approval.
                    $collected[$current] .= "\n" . $rawLine;
                }
            } elseif (trim($line) !== '' && $collected[$current] === '') {
                $collected[$current] = trim($line);
            }
        }
    }
    $fields = [];
    foreach ($collected as $key => $value) {
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                continue;
            }
        }
        $fields[$key] = $value;
    }
    // Ignore "slug" etc. that normalises to empty.
    $normalized = [];
    foreach ($fields as $key => $value) {
        if ($key === 'slug') {
            $slug = telegram_slugify((string) $value);
            if ($slug === '') {
                continue;
            }
            $normalized['slug'] = $slug;
            continue;
        }
        $normalized[$key] = $value;
    }
    return ['fields' => $normalized, 'recognized' => count($normalized)];
}

/* ------------------------------------------------------------------ */
/*  Drafts, images & approval pipeline                                */
/* ------------------------------------------------------------------ */
function pipeline_draft_for_chat(string|int $chatId): ?array
{
    $chatId = (string) $chatId;
    foreach (pipeline_all() as $sub) {
        if (($sub['status'] ?? '') === 'draft' && (string) ($sub['chat_id'] ?? '') === $chatId) {
            return $sub;
        }
    }
    return null;
}

function pipeline_latest_for_chat(string|int $chatId): ?array
{
    $chatId = (string) $chatId;
    $latest = null;
    foreach (pipeline_all() as $sub) {
        if ((string) ($sub['chat_id'] ?? '') !== $chatId) {
            continue;
        }
        if ($latest === null || strcmp((string) ($sub['updated_at'] ?? ''), (string) ($latest['updated_at'] ?? '')) >= 0) {
            $latest = $sub;
        }
    }
    return $latest;
}

/**
 * @return array{created:bool,submission:array}
 */
function pipeline_start_draft(string|int $chatId, string $fromName = ''): array
{
    $chatId = (string) $chatId;
    return pipeline_mutate(function (array &$subs, bool &$changed) use ($chatId, $fromName): array {
        foreach ($subs as $sub) {
            if (($sub['status'] ?? '') === 'draft' && (string) ($sub['chat_id'] ?? '') === $chatId) {
                return ['created' => false, 'submission' => $sub];
            }
        }
        $now = date('c');
        $sub = [
            'id'         => pipeline_generate_id($subs),
            'status'     => 'draft',
            'source'     => 'telegram',
            'chat_id'    => $chatId,
            'from_name'  => $fromName,
            'created_at' => $now,
            'updated_at' => $now,
            'product'    => pipeline_blank_product(),
            'images'     => [],
        ];
        $subs[]  = $sub;
        $changed = true;
        return ['created' => true, 'submission' => $sub];
    });
}

function pipeline_update_draft_fields(string $id, string $chatId, array $fields): ?array
{
    $chatId = (string) $chatId;
    return pipeline_mutate(function (array &$subs, bool &$changed) use ($id, $chatId, $fields): ?array {
        foreach ($subs as $i => $sub) {
            if ((string) ($sub['id'] ?? '') !== $id) {
                continue;
            }
            if (($sub['status'] ?? '') !== 'draft' || (string) ($sub['chat_id'] ?? '') !== $chatId) {
                return null;
            }
            $sub['product']    = pipeline_normalize_product_fields($fields, is_array($sub['product'] ?? null) ? $sub['product'] : []);
            $sub['updated_at'] = date('c');
            $subs[$i]          = $sub;
            $changed           = true;
            return $sub;
        }
        return null;
    });
}

/**
 * @return array{ok:bool,submission:?array,error:string}
 */
function pipeline_add_draft_image(string $id, string $chatId, array $image): array
{
    $chatId = (string) $chatId;
    return pipeline_mutate(function (array &$subs, bool &$changed) use ($id, $chatId, $image): array {
        foreach ($subs as $i => $sub) {
            if ((string) ($sub['id'] ?? '') !== $id) {
                continue;
            }
            if (($sub['status'] ?? '') !== 'draft' || (string) ($sub['chat_id'] ?? '') !== $chatId) {
                return ['ok' => false, 'submission' => null, 'error' => 'That draft is no longer open.'];
            }
            $images = is_array($sub['images'] ?? null) ? $sub['images'] : [];
            if (count($images) >= TELEGRAM_MAX_IMAGES) {
                return ['ok' => false, 'submission' => $sub, 'error' => 'You can add up to ' . TELEGRAM_MAX_IMAGES . ' photos per product.'];
            }
            $src = trim(telegram_clean_utf8((string) ($image['src'] ?? '')));
            if ($src === '') {
                return ['ok' => false, 'submission' => $sub, 'error' => 'Image path is missing.'];
            }
            $images[] = [
                'src' => $src,
                'alt' => trim(telegram_clean_utf8((string) ($image['alt'] ?? ''))),
            ];
            $sub['images']     = $images;
            $sub['updated_at'] = date('c');
            $subs[$i]          = $sub;
            $changed           = true;
            return ['ok' => true, 'submission' => $sub, 'error' => ''];
        }
        return ['ok' => false, 'submission' => null, 'error' => 'Draft not found.'];
    });
}

function telegram_delete_staged_file(string $src): void
{
    $src = ltrim(str_replace('\\', '/', $src), '/');
    if (!str_starts_with($src, 'assets/img/products/uploads/')) {
        return;
    }
    $base = basename($src);
    if (!str_starts_with($base, 'tg-')) {
        return;
    }
    $full = RIAGH_ROOT . '/' . $src;
    if (is_file($full)) {
        @unlink($full);
    }
}

/**
 * @param list<array<string,mixed>> $images
 */
function telegram_delete_staged_images(array $images): void
{
    foreach ($images as $img) {
        if (is_array($img)) {
            telegram_delete_staged_file((string) ($img['src'] ?? ''));
        }
    }
}

/**
 * @return list<string>
 */
function telegram_missing_requirements(array $sub): array
{
    $p     = is_array($sub['product'] ?? null) ? $sub['product'] : [];
    $miss  = [];
    if (trim((string) ($p['name'] ?? '')) === '') {
        $miss[] = 'product name';
    }
    if ((float) ($p['price'] ?? 0) <= 0) {
        $miss[] = 'price';
    }
    if (empty($sub['images']) || !is_array($sub['images'])) {
        $miss[] = 'at least one product photo';
    }
    return $miss;
}

/**
 * Move a draft into the pending review queue and notify admin chats.
 *
 * @return array{ok:bool,submission:?array,errors:list<string>}
 */
function pipeline_submit_draft(string $id, string $chatId): array
{
    $chatId = (string) $chatId;
    $result = pipeline_mutate(function (array &$subs, bool &$changed) use ($id, $chatId): array {
        foreach ($subs as $i => $sub) {
            if ((string) ($sub['id'] ?? '') !== $id) {
                continue;
            }
            if (($sub['status'] ?? '') !== 'draft' || (string) ($sub['chat_id'] ?? '') !== $chatId) {
                return ['ok' => false, 'submission' => null, 'errors' => ['That draft is no longer open.']];
            }
            $missing = telegram_missing_requirements($sub);
            if (!empty($missing)) {
                return ['ok' => false, 'submission' => $sub, 'errors' => $missing];
            }
            $product = pipeline_normalize_product_fields([], is_array($sub['product'] ?? null) ? $sub['product'] : []);
            if (trim((string) ($product['slug'] ?? '')) === '') {
                $product['slug'] = telegram_slugify((string) ($product['name'] ?? ''));
            }
            if ($product['short_name'] === '') {
                $product['short_name'] = $product['name'];
            }
            $images = [];
            foreach ((array) ($sub['images'] ?? []) as $img) {
                $src = trim(telegram_clean_utf8((string) ($img['src'] ?? '')));
                if ($src === '') {
                    continue;
                }
                $alt = trim(telegram_clean_utf8((string) ($img['alt'] ?? '')));
                $images[] = ['src' => $src, 'alt' => $alt !== '' ? $alt : $product['name']];
            }
            $now = date('c');
            $sub['product']      = $product;
            $sub['images']       = $images;
            $sub['status']       = 'pending';
            $sub['submitted_at'] = $now;
            $sub['updated_at']   = $now;
            $subs[$i]            = $sub;
            $changed             = true;
            return ['ok' => true, 'submission' => $sub, 'errors' => []];
        }
        return ['ok' => false, 'submission' => null, 'errors' => ['Draft not found.']];
    });

    if ($result['ok'] && !empty($result['submission']) && telegram_is_configured()) {
        $sub      = $result['submission'];
        $id       = (string) $sub['id'];
        $adminUrl = telegram_storefront_url('admin/pipeline.php?view=' . rawurlencode($id));
        $keyboard = ['inline_keyboard' => [
            [
                ['text' => '✅ Approve', 'callback_data' => 'pl:approve:' . $id],
                ['text' => '❌ Reject', 'callback_data' => 'pl:reject:' . $id],
            ],
            [
                ['text' => '🖥 Open in Studio Admin', 'url' => $adminUrl],
            ],
        ]];
        telegram_notify_admins(telegram_admin_pending_text($sub), $keyboard);
    }
    return $result;
}

function telegram_excerpt(string $text, int $max = 140): string
{
    $text = trim((string) preg_replace('/\s+/', ' ', $text));
    if ($text === '') {
        return '';
    }
    $len = function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
    if ($len <= $max) {
        return $text;
    }
    $cut = function_exists('mb_substr') ? mb_substr($text, 0, $max - 1) : substr($text, 0, $max - 1);
    return rtrim($cut) . '…';
}

function telegram_money(float $amount): string
{
    return function_exists('money') ? money($amount) : ('GH₵ ' . rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.'));
}

function telegram_draft_summary(array $sub): string
{
    $p     = is_array($sub['product'] ?? null) ? array_merge(pipeline_blank_product(), $sub['product']) : pipeline_blank_product();
    $lines = ['📝 Draft ' . (string) ($sub['id'] ?? '')];
    $add = static function (string $label, string $value) use (&$lines): void {
        if ($value !== '') {
            $lines[] = $label . ': ' . $value;
        }
    };
    $add('Name', (string) $p['name']);
    if ((float) $p['price'] > 0) {
        $add('Price', telegram_money((float) $p['price']));
    }
    if ($p['compare_at_price'] !== null && (float) $p['compare_at_price'] > 0) {
        $add('Compare price', telegram_money((float) $p['compare_at_price']));
    }
    $add('Short name', (string) $p['short_name']);
    $add('Subtitle', telegram_excerpt((string) $p['subtitle'], 100));
    $add('Category', (string) $p['category']);
    if (!empty($p['collections']) && is_array($p['collections'])) {
        $add('Collections', implode(', ', array_map('strval', $p['collections'])));
    }
    $add('Size', telegram_excerpt((string) $p['size'], 100));
    $add('Badge', (string) $p['badge']);
    $add('Short description', telegram_excerpt((string) $p['short_description'], 160));
    $add('Description', telegram_excerpt((string) $p['description'], 180));
    $add('Benefits', telegram_excerpt((string) $p['benefits'], 160));
    $add('How to use', telegram_excerpt((string) $p['how_to_use'], 160));
    $add('Ingredients', telegram_excerpt((string) $p['ingredients'], 160));
    $add('Allergens', telegram_excerpt((string) $p['allergens'], 120));
    $add('Important', telegram_excerpt((string) $p['important'], 140));
    if (!empty($p['featured'])) {
        $lines[] = 'Featured: yes';
    }
    if (!empty($p['is_bundle'])) {
        $lines[] = 'Bundle: yes';
    }
    $count = is_array($sub['images'] ?? null) ? count($sub['images']) : 0;
    $lines[] = 'Photos: ' . $count . '/' . TELEGRAM_MAX_IMAGES;
    $missing = telegram_missing_requirements($sub);
    $lines[] = 'Still needed: ' . (empty($missing) ? 'nothing — send /done to submit for approval.' : implode(', ', $missing));
    return implode("\n", $lines);
}

function telegram_help_text(): string
{
    $cols = [];
    foreach (telegram_collections() as $c) {
        $cols[] = $c['slug'];
    }
    $colLine = implode(', ', $cols);
    $template = "Name: Moringa Glow\n"
        . "Price: 120\n"
        . "Compare price: 150\n"
        . "Short name: Moringa Glow\n"
        . "Subtitle: Daily greens drink · 30 servings\n"
        . "Size: 300g pouch\n"
        . "Category: Wellness\n"
        . "Collections: " . ($cols[0] ?? 'wellness') . "\n"
        . "Badge: Bestseller\n"
        . "Short description: One-line summary\n"
        . "Description: Full product description\n"
        . "Benefits:\n- First benefit\n- Second benefit\n"
        . "How to use:\n- First step\n"
        . "Ingredients: ...\n"
        . "Allergens: ...\n"
        . "Important: Storage & caution notes";
    return "🛍 riahgh Product Upload Bot\n\n"
        . "Commands:\n"
        . "/newproduct — start a new product upload\n"
        . "/done — submit your draft for admin approval\n"
        . "/cancel — discard the current draft\n"
        . "/draft — review your current draft\n"
        . "/status — check your latest submission\n"
        . "/id — show this chat ID\n"
        . "/help — show this help\n\n"
        . "How to upload a product:\n"
        . "1. Send /newproduct\n"
        . "2. Send the product details in a message using the template below. Only Name and Price are required.\n"
        . "3. Send up to " . TELEGRAM_MAX_IMAGES . " product photos.\n"
        . "4. Send /done — your submission goes to the admin approval pipeline.\n\n"
        . "Template:\n" . $template . "\n\n"
        . "Collections: {$colLine}.\n"
        . "To edit a detail, just send another message with that line (e.g. Price: 130).";
}

function telegram_template_text(): string
{
    $cols = [];
    foreach (telegram_collections() as $c) {
        $cols[] = $c['slug'];
    }
    return "Send the product details in one message using this template (only Name and Price are required):\n\n"
        . "Name: \n"
        . "Price: \n"
        . "Compare price: (optional)\n"
        . "Short name: (optional)\n"
        . "Subtitle: (optional)\n"
        . "Size: (optional)\n"
        . "Category: (optional, e.g. Wellness)\n"
        . "Collections: (optional — " . implode(', ', $cols) . ")\n"
        . "Badge: (optional)\n"
        . "Short description: \n"
        . "Description: \n"
        . "Benefits:\n- \n"
        . "How to use:\n- \n"
        . "Ingredients: \n"
        . "Allergens: \n"
        . "Important: \n\n"
        . "After that, send up to " . TELEGRAM_MAX_IMAGES . " product photos, then /done.";
}

function telegram_admin_pending_text(array $sub): string
{
    $p    = is_array($sub['product'] ?? null) ? array_merge(pipeline_blank_product(), $sub['product']) : pipeline_blank_product();
    $imgs = is_array($sub['images'] ?? null) ? count($sub['images']) : 0;
    $lines = [
        '🆕 New product pending approval',
        '',
        'Name: ' . ((string) $p['name'] !== '' ? (string) $p['name'] : '(no name)'),
        'Price: ' . ((float) $p['price'] > 0 ? telegram_money((float) $p['price']) : '(not set)'),
    ];
    if ($p['compare_at_price'] !== null && (float) $p['compare_at_price'] > 0) {
        $lines[] = 'Compare price: ' . telegram_money((float) $p['compare_at_price']);
    }
    $lines[] = 'Category: ' . ((string) $p['category'] !== '' ? (string) $p['category'] : 'Wellness');
    if (!empty($p['collections']) && is_array($p['collections'])) {
        $lines[] = 'Collections: ' . implode(', ', array_map('strval', $p['collections']));
    }
    $lines[] = 'Photos: ' . $imgs;
    $lines[] = 'Submitted by: ' . ((string) ($sub['from_name'] ?? '') !== '' ? (string) $sub['from_name'] : 'Telegram user');
    $lines[] = 'Reference: ' . (string) ($sub['id'] ?? '');
    $lines[] = '';
    $lines[] = 'Review in Studio Admin: ' . telegram_storefront_url('admin/pipeline.php?view=' . rawurlencode((string) ($sub['id'] ?? '')));
    return implode("\n", $lines);
}

/**
 * Approve a pending submission: add the product to the catalogue.
 *
 * @return array{ok:bool,error:string,product:?array,submission:?array}
 */
function pipeline_approve(string $id, string $actor = 'admin', ?array $productOverride = null, ?array $imagesOverride = null, bool $allowRepublish = false): array
{
    $wasPending = false;
    $result = pipeline_mutate(function (array &$subs, bool &$changed) use ($id, $actor, $productOverride, $imagesOverride, $allowRepublish, &$wasPending): array {
        foreach ($subs as $i => $sub) {
            if ((string) ($sub['id'] ?? '') !== $id) {
                continue;
            }
            $status      = (string) ($sub['status'] ?? '');
            $isRepublish = $allowRepublish && $status === 'approved';
            if ($status !== 'pending' && !$isRepublish) {
                return ['ok' => false, 'error' => 'Only pending submissions can be approved (this one is ' . pipeline_status_label($status) . ').', 'product' => null, 'submission' => $sub];
            }
            $wasPending = $status === 'pending';
            $raw     = $productOverride !== null ? $productOverride : [];
            $product = pipeline_normalize_product_fields($raw, is_array($sub['product'] ?? null) ? $sub['product'] : []);
            $name    = trim((string) ($product['name'] ?? ''));
            $price   = (float) ($product['price'] ?? 0);
            if ($name === '') {
                return ['ok' => false, 'error' => 'Product name is required.', 'product' => null, 'submission' => $sub];
            }
            if ($price <= 0) {
                return ['ok' => false, 'error' => 'Price must be greater than zero.', 'product' => null, 'submission' => $sub];
            }

            $imagesSrc = $imagesOverride !== null ? $imagesOverride : (is_array($sub['images'] ?? null) ? $sub['images'] : []);
            $oldName   = trim((string) ($sub['product']['name'] ?? ''));
            $images    = [];
            $missingImages = [];
            foreach ($imagesSrc as $img) {
                if (!is_array($img)) {
                    continue;
                }
                $src = trim(telegram_clean_utf8((string) ($img['src'] ?? '')));
                if ($src === '') {
                    continue;
                }
                if (!preg_match('#^https?://#i', $src) && !is_file(RIAGH_ROOT . '/' . ltrim($src, '/'))) {
                    $missingImages[] = $src;
                    continue;
                }
                $alt = trim(telegram_clean_utf8((string) ($img['alt'] ?? '')));
                if ($alt === '' || ($oldName !== '' && $alt === $oldName) || ($oldName !== '' && $alt === telegram_clean_utf8($oldName))) {
                    $alt = $name;
                }
                $images[] = ['src' => $src, 'alt' => $alt];
            }
            if (!empty($missingImages)) {
                return ['ok' => false, 'error' => 'Product image file missing on the server: ' . implode(', ', $missingImages) . '. Please upload the product again.', 'product' => null, 'submission' => $sub];
            }
            if (empty($images)) {
                return ['ok' => false, 'error' => 'At least one product image is required.', 'product' => null, 'submission' => $sub];
            }

            $compare = $product['compare_at_price'] !== null ? (float) $product['compare_at_price'] : null;
            if ($compare !== null && $compare <= $price) {
                $compare = null;
            }
            $badge = trim((string) ($product['badge'] ?? ''));
            if ($badge === '' && $compare !== null) {
                $badge = 'Save ' . telegram_money($compare - $price);
            }
            $badge = $badge !== '' ? $badge : null;

            $collections = array_values(array_intersect(
                array_map('strval', (array) ($product['collections'] ?? [])),
                array_column(telegram_collections(), 'slug')
            ));
            if (empty($collections)) {
                $collections = [telegram_default_collection_slug()];
            }

            $shortDesc = trim((string) ($product['short_description'] ?? ''));
            $descText  = trim((string) ($product['description'] ?? ''));
            $paragraphs = array_values(array_filter(array_map('trim', preg_split('/\R{2,}/', $descText) ?: [])));
            if (empty($paragraphs) && $shortDesc !== '') {
                $paragraphs = [$shortDesc];
            }
            $linesOf = static function (string $rawText): array {
                $rows = preg_split('/\R/', $rawText) ?: [];
                return array_values(array_filter(array_map(
                    static fn(string $s): string => trim(ltrim($s, "-*• \t")),
                    $rows
                ), static fn(string $s): bool => $s !== ''));
            };
            $benefits = $linesOf((string) ($product['benefits'] ?? ''));
            $howToUse = $linesOf((string) ($product['how_to_use'] ?? ''));

            $catalogue    = db_all_products();
            $existingSlug = array_map(static fn(array $p): string => (string) ($p['slug'] ?? ''), $catalogue);
            $baseSlug     = telegram_slugify((string) ($product['slug'] ?? ''));
            if ($baseSlug === '') {
                $baseSlug = telegram_slugify($name);
            }
            if ($baseSlug === '') {
                $baseSlug = 'product';
            }
            $slug = $baseSlug;
            $n    = 2;
            while (in_array($slug, $existingSlug, true)) {
                $slug = $baseSlug . '-' . $n;
                $n++;
            }

            $ratingRaw = $productOverride['rating'] ?? null;
            $rating    = $ratingRaw !== null ? max(0.0, min(5.0, (float) $ratingRaw)) : 4.8;

            $newProduct = [
                'slug'              => $slug,
                'name'              => $name,
                'short_name'        => trim((string) ($product['short_name'] ?? '')) !== '' ? trim((string) $product['short_name']) : $name,
                'subtitle'          => trim((string) ($product['subtitle'] ?? '')),
                'price'             => round($price, 2),
                'compare_at_price'  => $compare !== null ? round($compare, 2) : null,
                'badge'             => $badge,
                'category'          => trim((string) ($product['category'] ?? '')) !== '' ? trim((string) $product['category']) : 'Wellness',
                'collections'       => $collections,
                'featured'          => !empty($product['featured']),
                'featured_rank'     => count($catalogue) + 1,
                'is_bundle'         => !empty($product['is_bundle']),
                'rating'            => round($rating, 1),
                'review_count'      => 0,
                'art'               => 'pouch',
                'art_tone'          => 'sage',
                'size'              => trim((string) ($product['size'] ?? '')),
                'images'            => $images,
                'short_description' => $shortDesc,
                'description'       => $paragraphs ?: [$shortDesc],
                'benefits'          => $benefits,
                'how_to_use'        => $howToUse,
                'ingredients'       => trim((string) ($product['ingredients'] ?? '')),
                'allergens'         => trim((string) ($product['allergens'] ?? '')),
                'faqs'              => [],
                'important'         => trim((string) ($product['important'] ?? '')),
                'reviews'           => [],
                'pairs_with'        => [],
            ];
            $catalogue[] = $newProduct;
            if (!db_save_products($catalogue)) {
                $dbError = function_exists('db_last_error') ? trim(db_last_error()) : '';
                telegram_log(['action' => 'approve_failed', 'id' => $id, 'slug' => $slug, 'error' => $dbError]);
                $msg = 'Could not save the product catalogue.';
                if ($dbError !== '') {
                    $msg .= ' Database error: ' . telegram_excerpt($dbError, 300);
                } else {
                    $msg .= ' Check database permissions and try again.';
                }
                return ['ok' => false, 'error' => $msg, 'product' => null, 'submission' => $sub];
            }
            // Confirm the new product really persisted before reporting success.
            $savedOk = false;
            foreach (db_all_products() as $savedProduct) {
                if ((string) ($savedProduct['slug'] ?? '') === $slug) {
                    $savedOk = true;
                    break;
                }
            }
            if (!$savedOk) {
                return ['ok' => false, 'error' => 'The product was not saved in the catalogue. Check database permissions and try again.', 'product' => null, 'submission' => $sub];
            }

            $now = date('c');
            $sub['product']       = array_merge($product, ['slug' => $slug, 'collections' => $collections, 'badge' => $badge ?? '']);
            $sub['images']        = $images;
            $sub['status']        = 'approved';
            $sub['reviewed_at']   = $now;
            $sub['reviewed_by']   = $actor;
            if ($isRepublish) {
                $sub['republished_at'] = $now;
            } else {
                $sub['approved_at'] = $now;
            }
            $sub['product_slug']  = $slug;
            $sub['updated_at']    = $now;
            $subs[$i]             = $sub;
            $changed              = true;
            return ['ok' => true, 'error' => '', 'product' => $newProduct, 'submission' => $sub];
        }
        return ['ok' => false, 'error' => 'Submission not found.', 'product' => null, 'submission' => null];
    });

    if ($result['ok'] && !empty($result['product']) && !empty($result['submission'])) {
        $sub = $result['submission'];
        $slug = (string) ($result['product']['slug'] ?? '');
        $url  = telegram_storefront_url('product.php?slug=' . rawurlencode($slug));
        telegram_log(['action' => $wasPending ? 'approved' : 'republished', 'id' => $id, 'slug' => $slug, 'by' => $actor]);
        if ($wasPending && telegram_is_configured() && (string) ($sub['chat_id'] ?? '') !== '') {
            $text = "🎉 Great news! Your product \"" . (string) ($result['product']['name'] ?? '') . "\" has been approved and is now live in the riahgh store.\n\n" . $url;
            telegram_send_message((string) $sub['chat_id'], $text);
        }
    }
    return $result;
}

/**
 * Reject a pending submission and clean up its staged photos.
 *
 * @return array{ok:bool,error:string,submission:?array}
 */
function pipeline_reject(string $id, string $reason = '', string $actor = 'admin'): array
{
    $imagesToDelete = [];
    $result = pipeline_mutate(function (array &$subs, bool &$changed) use ($id, $reason, $actor, &$imagesToDelete): array {
        foreach ($subs as $i => $sub) {
            if ((string) ($sub['id'] ?? '') !== $id) {
                continue;
            }
            if (($sub['status'] ?? '') !== 'pending') {
                return ['ok' => false, 'error' => 'Only pending submissions can be rejected.', 'submission' => $sub];
            }
            $imagesToDelete = is_array($sub['images'] ?? null) ? $sub['images'] : [];
            $now = date('c');
            $sub['status']        = 'rejected';
            $sub['reject_reason'] = trim($reason);
            $sub['reviewed_at']   = $now;
            $sub['reviewed_by']   = $actor;
            $sub['rejected_at']   = $now;
            $sub['images']        = [];
            $sub['updated_at']    = $now;
            $subs[$i]             = $sub;
            $changed              = true;
            return ['ok' => true, 'error' => '', 'submission' => $sub];
        }
        return ['ok' => false, 'error' => 'Submission not found.', 'submission' => null];
    });

    if ($result['ok']) {
        telegram_delete_staged_images($imagesToDelete);
        $sub = $result['submission'];
        telegram_log(['action' => 'rejected', 'id' => $id, 'by' => $actor]);
        if (telegram_is_configured() && !empty($sub) && (string) ($sub['chat_id'] ?? '') !== '') {
            $name = (string) ($sub['product']['name'] ?? 'Product');
            $text = "❌ Your product submission \"" . $name . "\" was not approved.";
            if (trim((string) ($sub['reject_reason'] ?? '')) !== '') {
                $text .= "\nReason: " . trim((string) $sub['reject_reason']);
            }
            $text .= "\n\nYou can start a new upload with /newproduct.";
            telegram_send_message((string) $sub['chat_id'], $text);
        }
    }
    return $result;
}

/**
 * Cancel a chat's draft (deletes its staged photos and removes the record).
 *
 * @return array{ok:bool,error:string}
 */
function pipeline_cancel_draft(string $id, string $chatId): array
{
    $imagesToDelete = [];
    $result = pipeline_mutate(function (array &$subs, bool &$changed) use ($id, $chatId, &$imagesToDelete): array {
        foreach ($subs as $i => $sub) {
            if ((string) ($sub['id'] ?? '') !== $id) {
                continue;
            }
            if (($sub['status'] ?? '') !== 'draft' || (string) ($sub['chat_id'] ?? '') !== (string) $chatId) {
                return ['ok' => false, 'error' => 'No open draft found.'];
            }
            $imagesToDelete = is_array($sub['images'] ?? null) ? $sub['images'] : [];
            unset($subs[$i]);
            $changed = true;
            return ['ok' => true, 'error' => ''];
        }
        return ['ok' => false, 'error' => 'No open draft found.'];
    });
    if ($result['ok']) {
        telegram_delete_staged_images($imagesToDelete);
    }
    return $result;
}

/**
 * Remove a submission record from the pipeline (optionally deleting staged files).
 *
 * @return array{ok:bool,error:string}
 */
function pipeline_delete_submission(string $id): array
{
    $entry = null;
    $result = pipeline_mutate(function (array &$subs, bool &$changed) use ($id, &$entry): array {
        foreach ($subs as $i => $sub) {
            if ((string) ($sub['id'] ?? '') !== $id) {
                continue;
            }
            $entry = $sub;
            unset($subs[$i]);
            $changed = true;
            return ['ok' => true, 'error' => ''];
        }
        return ['ok' => false, 'error' => 'Submission not found.'];
    });
    if ($result['ok'] && is_array($entry) && ($entry['status'] ?? '') !== 'approved') {
        telegram_delete_staged_images(is_array($entry['images'] ?? null) ? $entry['images'] : []);
    }
    return $result;
}

/* ------------------------------------------------------------------ */
/*  Incoming photo storage                                            */
/* ------------------------------------------------------------------ */
/**
 * Store an incoming Telegram photo/ document as a staged product upload.
 *
 * @return array{ok:bool,src:string,error:string}
 */
function telegram_store_product_photo(string $fileId, array $sub): array
{
    $download = telegram_download_file($fileId);
    if (!$download['ok']) {
        return ['ok' => false, 'src' => '', 'error' => $download['error'] !== '' ? $download['error'] : 'Could not download the photo.'];
    }
    $tmp = $download['path'];
    try {
        if ($download['size'] <= 0) {
            return ['ok' => false, 'src' => '', 'error' => 'The photo is empty.'];
        }
        if ($download['size'] > TELEGRAM_MAX_IMAGE_BYTES) {
            return ['ok' => false, 'src' => '', 'error' => 'That photo is larger than 5 MB. Please send a smaller one.'];
        }
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime    = strtolower((string) $download['mime']);
        if (!isset($allowed[$mime])) {
            return ['ok' => false, 'src' => '', 'error' => 'Unsupported image type. Please send a JPG, PNG or WEBP photo.'];
        }
        $uploadDir = RIAGH_ROOT . '/assets/img/products/uploads';
        if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
            return ['ok' => false, 'src' => '', 'error' => 'Upload folder is not writable.'];
        }
        $safeId   = preg_replace('/[^a-zA-Z0-9-]/', '', (string) ($sub['id'] ?? 'draft')) ?: 'draft';
        $filename = 'tg-' . strtolower($safeId) . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
        $dest     = $uploadDir . '/' . $filename;
        $moved    = @rename($tmp, $dest);
        if (!$moved) {
            $moved = @copy($tmp, $dest);
        }
        if (!$moved) {
            return ['ok' => false, 'src' => '', 'error' => 'Could not save the photo on the server.'];
        }
        optimize_product_image_file($dest, $mime);
        @chmod($dest, 0644);
        return ['ok' => true, 'src' => 'assets/img/products/uploads/' . $filename, 'error' => ''];
    } finally {
        if (is_file($tmp)) {
            @unlink($tmp);
        }
    }
}

/* ------------------------------------------------------------------ */
/*  Telegram update handlers                                          */
/* ------------------------------------------------------------------ */
function telegram_extract_image_file_id(array $message): ?string
{
    if (!empty($message['photo']) && is_array($message['photo'])) {
        $photos = $message['photo'];
        $last   = end($photos);
        $id     = is_array($last) ? trim((string) ($last['file_id'] ?? '')) : '';
        return $id !== '' ? $id : null;
    }
    if (!empty($message['document']) && is_array($message['document'])) {
        $doc  = $message['document'];
        $mime = strtolower(trim((string) ($doc['mime_type'] ?? '')));
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $id = trim((string) ($doc['file_id'] ?? ''));
            return $id !== '' ? $id : null;
        }
    }
    return null;
}

function telegram_reply(string|int $chatId, string $text, ?array $replyMarkup = null): void
{
    telegram_send_message($chatId, $text, $replyMarkup);
}

function telegram_handle_update(array $update): void
{
    $updateId = (int) ($update['update_id'] ?? 0);
    if ($updateId > 0) {
        $state  = db_get_setting('telegram_state', []);
        $lastId = (int) ($state['last_update_id'] ?? 0);
        if ($updateId <= $lastId) {
            telegram_log(['action' => 'update', 'skipped' => 'duplicate', 'update_id' => $updateId]);
            return;
        }
    }
    try {
        if (!telegram_enabled()) {
            telegram_log(['action' => 'update', 'skipped' => 'bot disabled', 'update_id' => $updateId]);
            return;
        }
        if (isset($update['message']) && is_array($update['message'])) {
            telegram_handle_message($update['message']);
        } elseif (isset($update['callback_query']) && is_array($update['callback_query'])) {
            telegram_handle_callback_query($update['callback_query']);
        } else {
            telegram_log(['action' => 'update', 'ignored' => array_keys($update), 'update_id' => $updateId]);
        }
    } catch (Throwable $e) {
        telegram_log(['action' => 'update', 'ok' => false, 'update_id' => $updateId, 'error' => $e->getMessage()]);
    } finally {
        if ($updateId > 0) {
            db_set_setting('telegram_state', ['last_update_id' => $updateId, 'updated_at' => date('c')]);
        }
    }
}

function telegram_handle_message(array $message): void
{
    $chatId = (string) ($message['chat']['id'] ?? '');
    if ($chatId === '') {
        return;
    }
    $from     = is_array($message['from'] ?? null) ? $message['from'] : [];
    $fromName = trim((string) ($from['first_name'] ?? '') . ' ' . (string) ($from['last_name'] ?? ''));
    if ($fromName === '') {
        $fromName = trim((string) ($from['username'] ?? ''));
    }
    $text    = isset($message['text']) && is_string($message['text']) ? trim($message['text']) : '';
    $caption = isset($message['caption']) && is_string($message['caption']) ? trim($message['caption']) : '';
    telegram_log([
        'action'     => 'message',
        'chat_id'    => $chatId,
        'from'       => $fromName,
        'has_text'   => $text !== '',
        'has_media'  => telegram_extract_image_file_id($message) !== null,
    ]);

    if ($text !== '' && str_starts_with($text, '/')) {
        telegram_handle_command($chatId, $fromName, $text);
        return;
    }
    $fileId = telegram_extract_image_file_id($message);
    if ($fileId !== null) {
        telegram_handle_incoming_photo($chatId, $fileId, $caption);
        return;
    }
    if ($text !== '' || $caption !== '') {
        telegram_handle_plain_details($chatId, $text !== '' ? $text : $caption);
        return;
    }
    telegram_reply($chatId, "I can only read text and product photos. Send /help for instructions.");
}

function telegram_handle_command(string $chatId, string $fromName, string $text): void
{
    $parts   = preg_split('/\s+/', $text, 2) ?: [$text];
    $cmd     = strtolower((string) preg_replace('/@.*$/', '', ltrim((string) ($parts[0] ?? ''), '/')));
    $args    = trim((string) ($parts[1] ?? ''));
    switch ($cmd) {
        case 'start':
        case 'help':
            telegram_reply($chatId, telegram_help_text());
            return;

        case 'id':
        case 'chatid':
            telegram_reply($chatId, "Chat ID: {$chatId}\n\nAdd this to Studio Admin → Product Pipeline → Admin chat IDs to receive approval notifications.");
            return;

        case 'new':
        case 'newproduct':
        case 'add':
        case 'addproduct':
        case 'upload':
            $res = pipeline_start_draft($chatId, $fromName);
            if ($res['created']) {
                telegram_reply($chatId, "🆕 New draft started (" . $res['submission']['id'] . ").\n\n" . telegram_template_text());
            } else {
                $sub = $res['submission'];
                telegram_reply($chatId, "You already have an open draft (" . $sub['id'] . ").\n\n" . telegram_draft_summary($sub) . "\n\nSend a detail message to update it, send photos, /done to submit, or /cancel to start over.");
            }
            return;

        case 'cancel':
            $draft = pipeline_draft_for_chat($chatId);
            if (!$draft) {
                telegram_reply($chatId, 'You have no open draft to cancel.');
                return;
            }
            pipeline_cancel_draft((string) $draft['id'], $chatId);
            telegram_reply($chatId, '🗑 Draft ' . $draft['id'] . ' cancelled and its photos removed. Send /newproduct to start again.');
            return;

        case 'done':
        case 'submit':
            $draft = pipeline_draft_for_chat($chatId);
            if (!$draft) {
                telegram_reply($chatId, 'You have no open draft. Send /newproduct to start a product upload.');
                return;
            }
            $res = pipeline_submit_draft((string) $draft['id'], $chatId);
            if ($res['ok']) {
                telegram_reply(
                    $chatId,
                    "✅ Submitted for approval!\n\nReference: " . $res['submission']['id'] . "\nProduct: " . ($res['submission']['product']['name'] ?? '') . "\nPhotos: " . count($res['submission']['images'] ?? []) . "\n\nAn admin will review it shortly. You'll get a message here once it's approved or rejected."
                );
            } else {
                telegram_reply($chatId, "⚠️ Can't submit yet.\n\n" . telegram_draft_summary($res['submission'] ?? $draft) . "\n\nPlease add what's missing and send /done again.");
            }
            return;

        case 'draft':
            $draft = pipeline_draft_for_chat($chatId);
            if (!$draft) {
                telegram_reply($chatId, 'No open draft. Send /newproduct to start a product upload.');
                return;
            }
            telegram_reply($chatId, telegram_draft_summary($draft) . "\n\nSend a detail message (e.g. Price: 130) to edit, send photos, or /done to submit.");
            return;

        case 'status':
            $draft = pipeline_draft_for_chat($chatId);
            if ($draft) {
                telegram_reply($chatId, telegram_draft_summary($draft) . "\n\nSend /done when you are ready to submit.");
                return;
            }
            $latest = pipeline_latest_for_chat($chatId);
            if (!$latest) {
                telegram_reply($chatId, 'No submissions yet. Send /newproduct to start.');
                return;
            }
            $name   = (string) ($latest['product']['name'] ?? 'Product');
            $status = pipeline_status_label((string) ($latest['status'] ?? ''));
            $msg    = "Latest submission: {$latest['id']}\nProduct: {$name}\nStatus: {$status}";
            if (($latest['status'] ?? '') === 'rejected' && trim((string) ($latest['reject_reason'] ?? '')) !== '') {
                $msg .= "\nReason: " . $latest['reject_reason'];
            }
            if (($latest['status'] ?? '') === 'approved' && !empty($latest['product_slug'])) {
                $msg .= "\nLink: " . telegram_storefront_url('product.php?slug=' . rawurlencode((string) $latest['product_slug']));
            }
            telegram_reply($chatId, $msg);
            return;

        case 'skip':
            telegram_reply($chatId, 'No fields are mandatory except Name, Price and at least one photo. Just leave anything else out of your details message.');
            return;

        default:
            telegram_reply($chatId, "Unknown command /{$cmd}. Send /help to see what I can do.");
            return;
    }
}

function telegram_handle_plain_details(string $chatId, string $text): void
{
    $draft = pipeline_draft_for_chat($chatId);
    if (!$draft) {
        telegram_reply($chatId, "Send /newproduct first to start a product upload, then send the product details and photos.");
        return;
    }
    $parsed = telegram_parse_product_details($text);
    if (($parsed['recognized'] ?? 0) === 0) {
        telegram_reply($chatId, "I couldn't find any product fields in that message. Send lines like:\n\nName: Moringa Glow\nPrice: 120\nDescription: ...\n\nSend /draft to see what I have so far.");
        return;
    }
    $updated = pipeline_update_draft_fields((string) $draft['id'], $chatId, $parsed['fields']);
    if ($updated === null) {
        telegram_reply($chatId, 'That draft is no longer open. Send /newproduct to start again.');
        return;
    }
    telegram_reply($chatId, "✅ Details saved.\n\n" . telegram_draft_summary($updated) . "\n\nSend more details to edit, send product photos, or /done to submit.");
}

function telegram_handle_incoming_photo(string $chatId, string $fileId, string $caption): void
{
    $draft = pipeline_draft_for_chat($chatId);
    if (!$draft) {
        telegram_reply($chatId, "I don't have an open draft for this chat. Send /newproduct first, then send the product photos.");
        return;
    }
    $currentCount = is_array($draft['images'] ?? null) ? count($draft['images']) : 0;
    if ($currentCount >= TELEGRAM_MAX_IMAGES) {
        telegram_reply($chatId, '📸 You already added ' . TELEGRAM_MAX_IMAGES . ' photos (the maximum). Send /done to submit or /cancel to start over.');
        return;
    }
    $stored = telegram_store_product_photo($fileId, $draft);
    if (!$stored['ok']) {
        telegram_reply($chatId, '❌ Could not save that photo: ' . $stored['error']);
        return;
    }
    $added = pipeline_add_draft_image((string) $draft['id'], $chatId, ['src' => $stored['src'], 'alt' => '']);
    if (!$added['ok']) {
        telegram_delete_staged_file($stored['src']);
        telegram_reply($chatId, '❌ Could not add that photo: ' . $added['error']);
        return;
    }
    $sub = $added['submission'];
    $note = '';
    if ($caption !== '') {
        $parsed = telegram_parse_product_details($caption);
        if (($parsed['recognized'] ?? 0) > 0) {
            $updated = pipeline_update_draft_fields((string) $sub['id'], $chatId, $parsed['fields']);
            if ($updated !== null) {
                $sub  = $updated;
                $note = ' Caption details saved.';
            }
        }
    }
    $count = count($sub['images'] ?? []);
    telegram_reply($chatId, "📸 Photo saved ({$count}/" . TELEGRAM_MAX_IMAGES . ").{$note}\n\n" . telegram_draft_summary($sub) . "\n\nSend another photo or /done to submit.");
}

function telegram_handle_callback_query(array $callback): void
{
    $callbackId = (string) ($callback['id'] ?? '');
    $data       = (string) ($callback['data'] ?? '');
    $message    = is_array($callback['message'] ?? null) ? $callback['message'] : [];
    $chatId     = (string) ($message['chat']['id'] ?? ($callback['from']['id'] ?? ''));
    $messageId  = (int) ($message['message_id'] ?? 0);

    if (!telegram_is_admin_chat($chatId)) {
        telegram_answer_callback_query($callbackId, 'This chat is not authorised to approve products.', true);
        return;
    }
    if (preg_match('/^pl:(approve|reject):([A-Za-z0-9-]+)$/', $data, $m)) {
        $action = $m[1];
        $subId  = $m[2];
        if ($action === 'approve') {
            $res = pipeline_approve($subId, 'Telegram');
        } else {
            $res = pipeline_reject($subId, 'Rejected via Telegram', 'Telegram');
        }
        if ($res['ok']) {
            telegram_answer_callback_query($callbackId, $action === 'approve' ? 'Approved and published.' : 'Submission rejected.');
            if ($messageId > 0) {
                $original = trim((string) ($message['text'] ?? 'Product submission'));
                $suffix   = $action === 'approve'
                    ? "\n\n✅ Approved and published to the store."
                    : "\n\n❌ Rejected.";
                telegram_edit_message_text($chatId, $messageId, telegram_excerpt($original, 3600) . $suffix);
            }
        } else {
            telegram_answer_callback_query($callbackId, (string) ($res['error'] ?? 'Could not complete that action.'), true);
        }
        return;
    }
    telegram_answer_callback_query($callbackId, 'Unknown action.');
}
