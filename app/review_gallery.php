<?php
declare(strict_types=1);

/**
 * Curated customer review media (WhatsApp / TikTok / status screenshots and
 * short videos) mapped to the product each review is about.
 *
 * Media lives in assets/media/reviews/ (not assets/img/reviews/) so the admin
 * deploy engine copies the tracked gallery to the live site instead of
 * treating it as runtime-only uploads.
 *
 * @return array{product_reviews: array<string, list<array<string, mixed>>>, store_reviews: list<array<string, mixed>>}
 */
return [
    'product_reviews' => [
        'ozempic-10kg-capsules-full-pack-60' => [
            [
                'image' => 'assets/media/reviews/review-654-ozempic-california.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Massive improvement after one box',
                'body' => 'I’m finishing my first 60 capsules and I’m already seeing massive improvement, even though I wasn’t taking it every day. I used it with California Dieters’ tea and I’m seeing great results. I can’t wait to see what box two does.',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-655-ozempic-transformation.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Started losing weight in 4 days',
                'body' => 'This has been like magic for me — I started losing weight just 4 days after using it. It works for both weight loss and a flat tummy, and taking it with the Detox tea was the perfect combo. I was shocked by my day 5 photos.',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-665-ozempic-magic.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'This medicine is magic',
                'body' => 'This medicine is magic — mine is almost finished and I was wondering where to get more. Don’t sleep on it, and your price is much better than what I paid elsewhere. I ordered for a wholesaler and after sharing some with my elder sister, she has lost weight too.',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-676-ozempic-fire.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'The Ozempic is fire',
                'body' => 'The Ozempic is fire — it’s really working on my body. Just after taking the first 10 pills I’m loving my body already. I can stay the whole day without feeling like eating, just drinking plenty of water and a few biscuits. Thank you so much, Ria — I can’t wait to share my before and after pictures with you!',
                'date' => '2026-12-30',
            ],
        ],

        'detox-30-days' => [
            [
                'image' => 'assets/media/reviews/review-656-detox-before-after.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Less than one week and my tummy is flatter',
                'body' => 'I took these photos before starting and less than one week later the difference is clear. My tummy is visibly flatter — I had to share it!',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-657-detox-tea-bag.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Even better than the usual way',
                'body' => 'I can tear the tea bag, dilute the black seeds and drink it — and honestly your medicine is the best. Even using it the normal way is amazing, but this way is next level.',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-658-detox-transformation.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'My full-body transformation',
                'body' => 'The before and after speaks for itself. I stayed consistent with my Detox 30 Days routine and the change in my body gave me so much confidence.',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-664-detox-menstruation.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'My period came back after 6 months',
                'body' => 'I don’t know how to thank you for what your detox tea has done for me. It had been 6 months since I saw my period, and after taking your tea it came back and flowed properly. I’m so happy with what I’m seeing.',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-670-detox-flow.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'A must-have for every household',
                'body' => 'Good morning, Rita — this detox tea is a must-have for every household. The way I flowed this month, oh my! I was even scared, but the tea is really good. I’m hoping to order another 4 packs before this one finishes.',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-671-detox-weightloss.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'My boyfriend noticed I’m losing weight',
                'body' => 'Guess what — my boyfriend saw me today and said I’m losing weight and my tummy is reducing, so I should buy 3 of your detox tea for him to try too. So I’m buying 3 packs!',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-673-detox-scar-cream.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Tummy down from 35 to 31',
                'body' => 'Honestly, your product is A1 — my tummy has reduced from 35 to 31. The scar cream is very good too: I had a motorcycle accident and a big scar on my knee, and now it has reduced and become almost flat, leaving only a small mark.',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-675-detox-evening.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'A bit of relief already',
                'body' => 'Good evening, Ria — I just started taking the detox tea. To be honest, the kind of phlegm I see when I pass stool is not easy, so I think the best time to take it is in the evening when you’re home. I feel a bit of relief now and I can’t wait to start wearing my crop tops again!',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-677-detox-best.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Even my husband finished it',
                'body' => 'Good morning dear, I’m back again! I had an emergency and travelled outside the country, leaving my detox tea behind. I returned a few days ago and my husband had finished them — he said this is the best product I have ever bought!',
                'date' => '2026-12-30',
            ],
            [
                'video' => 'assets/media/reviews/review-877-weightloss.mp4',
                'poster' => 'assets/media/reviews/poster-877.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Before, after a week, and now',
                'body' => 'The three photos say it all — from my before picture to after one week and now, the change is unbelievable. Detox 30 Days helped me stay consistent and feel like myself again.',
                'date' => '2026-12-30',
            ],
            [
                'video' => 'assets/media/reviews/review-878-tummy.mp4',
                'poster' => 'assets/media/reviews/poster-878.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Just 5 days and my tummy changed',
                'body' => 'This was me before starting the product, and this is me now — just 5 days after I started taking it. The difference in my tummy is crazy, and I’m excited to keep going!',
                'date' => '2026-12-30',
            ],
            [
                'video' => 'assets/media/reviews/review-879-transformation.mp4',
                'poster' => 'assets/media/reviews/poster-879.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'My confidence is through the roof',
                'body' => 'The before and after photos show exactly how I feel — lighter, flatter and so much more confident. Staying consistent with Detox 30 Days was so worth it.',
                'date' => '2026-12-30',
            ],
            [
                'video' => 'assets/media/reviews/review-880-detox-prep.mp4',
                'poster' => 'assets/media/reviews/poster-880.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Making my Detox 30 Days tea',
                'body' => 'I’m showing my real before-and-after tummy photos while I make my Detox 30 Days tea. Less than one week in and I can already see the difference — this is my daily ritual now!',
                'date' => '2026-12-30',
            ],
            [
                'video' => 'assets/media/reviews/review-882-tummy.mp4',
                'poster' => 'assets/media/reviews/poster-882.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Tummy transformation in one video',
                'body' => 'The before and after in my tummy is clear — I stayed consistent with my Detox 30 Days routine and the bloating and fullness went down. I feel lighter and more confident.',
                'date' => '2026-12-30',
            ],
        ],

        'detox-30-days-lipo6-black-combo' => [
            [
                'image' => 'assets/media/reviews/review-659-detox-lipo6.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Tummy down from 36 to 34',
                'body' => 'I used the Detox tea and Lipo-6 together for just 5 packs and my tummy size went from 36 to 34. It also keeps me going to the toilet twice a day and I can see the difference. The medicine is so, so good.',
                'date' => '2026-12-30',
            ],
        ],

        'riah-essentials-tummy-wrap-waist-trimmer-belt' => [
            [
                'image' => 'assets/media/reviews/review-660-tummy-wrap.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Best tummy wrap I’ve bought',
                'body' => 'Mama, good morning! I’ve bought tummy wraps before, but yours is the best one — thank you so much. I’m so happy with it.',
                'date' => '2026-12-30',
            ],
        ],

        'detox-30-days-ozempic-10kg-combo' => [
            [
                'image' => 'assets/media/reviews/review-661-detox-ozempic.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 4,
                'title' => 'The combo is strong — take it easy',
                'body' => 'The Detox tea and Ozempic combo is really strong. Three days in I hadn’t eaten anything and didn’t even feel like eating, so I was worried I was falling sick because I didn’t understand why I’d gone off food I usually like. It works, but listen to your body.',
                'date' => '2026-12-30',
            ],
        ],

        'ultimate-maca-gummies-7500mg-120' => [
            [
                'image' => 'assets/media/reviews/review-662-maca-gummies.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Recommended by a friend',
                'body' => 'A friend recommended you to me and I trusted the product because of the result I saw on her after she took the gummies. Thank you — I’m excited to start mine!',
                'date' => '2026-12-30',
            ],
        ],

        'ultimate-maca-c4-oil-serum-300ml' => [
            [
                'image' => 'assets/media/reviews/review-668-c4-routine.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'My oil is almost finished — I can’t miss a day',
                'body' => 'I’m back for 2 oils, 2 powders and 1 pill; my oil is almost finished and I don’t want to miss a day. Yesterday three girls walked up to me to tell me I have a nice ass and that I should keep doing whatever I’m doing. I’m using the oil with the syrup and cream — I’m not playing at all!',
                'date' => '2026-12-30',
            ],
            [
                'image' => 'assets/media/reviews/review-669-c4-oil.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'The C4 oil is a game changer',
                'body' => 'Only 7 C4 oils left before it completely sells out — this one is a game changer. I’m planning to get the cream next. I’m shy, otherwise I would have shown you my hips and butt!',
                'date' => '2026-12-30',
            ],
        ],

        'leefar-womens-probiotic-slippery-elm-60' => [
            [
                'image' => 'assets/media/reviews/review-674-slippery-elm.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'Slippery elm is the goat',
                'body' => 'This slippery elm is the goat — I didn’t know it would be like this! My friend and I shared one container and we haven’t even finished it. Everywhere is just wet and slimy, I can’t even wash myself in peace! Imagine if I were the only one taking it — I’d have to beg my ex. We didn’t finish one ooo!',
                'date' => '2026-12-30',
            ],
        ],

        'slim-plus-fat-burner-15-days' => [
            [
                'video' => 'assets/media/reviews/review-881-slim-plus.mp4',
                'poster' => 'assets/media/reviews/poster-881.jpg',
                'name' => 'Verified buyer',
                'location' => '',
                'rating' => 5,
                'title' => 'After one strip — look at my tummy',
                'body' => 'I took this before photo and then this after just one strip of Slim Plus Fat Burner. The change in my waist and tummy is real — I had to share it!',
                'date' => '2026-12-30',
            ],
        ],
    ],

    // Reviews that are not tied to a single product page. They appear in the
    // general Customer Reviews listing only.
    'store_reviews' => [
        [
            'image' => 'assets/media/reviews/review-663-scars.jpg',
            'name' => 'Verified buyer',
            'location' => '',
            'rating' => 5,
            'title' => 'My scars started fading in under a week',
            'body' => 'I’ve tried so many products for my scars, but this is the first one that actually showed visible results in under a week. The scars started fading, my skin texture improved, and it didn’t irritate my skin at all. Definitely worth it!',
            'date' => '2026-12-30',
        ],
        [
            'image' => 'assets/media/reviews/review-666-delivery-kumasi.jpg',
            'name' => 'Verified buyer',
            'location' => '',
            'rating' => 5,
            'title' => 'Affordable delivery from Accra to Kumasi',
            'body' => 'Ria, your delivery service is very affordable. I was worried about buying because delivery from Accra to my house in Kumasi usually costs me 60 cedis, but your delivery service charged me much less and brought it straight to my house. I was very happy — thank you!',
            'date' => '2026-12-30',
        ],
    ],
];
