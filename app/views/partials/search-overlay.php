<div class="search-panel" id="searchPanel" aria-hidden="true" role="dialog" aria-modal="true" aria-label="Search riahgh">
  <div class="search-panel__head">
    <p class="eyebrow">Search riahgh</p>
    <button class="icon-btn" type="button" data-search-close aria-label="Close search"><?= icon('close') ?></button>
  </div>
  <form class="search-form" action="<?= e(base_url('shop.php')) ?>" method="get" role="search">
    <span class="search-form__icon"><?= icon('search') ?></span>
    <label class="sr-only" for="searchInput">Search products</label>
    <input id="searchInput" name="q" type="search" placeholder="Try “moringa”, “soap”, “gift”…" autocomplete="off" spellcheck="false">
    <button class="btn btn--primary btn--sm" type="submit">Search</button>
  </form>
  <div class="search-results" id="searchResults" aria-live="polite">
    <p class="search-hint">Popular right now: <button type="button" data-search-suggest="Moringa">Moringa Glow</button> · <button type="button" data-search-suggest="soap">Glow Bar</button> · <button type="button" data-search-suggest="bundle">Bundles</button> · <button type="button" data-search-suggest="feminine">Fresh Bloom</button></p>
  </div>
  <p class="search-panel__foot">Press <kbd>Esc</kbd> to close · <kbd>Enter</kbd> to see all results</p>
</div>
