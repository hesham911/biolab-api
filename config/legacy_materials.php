<?php

/*
|--------------------------------------------------------------------------
| Legacy material re-derivation overrides
|--------------------------------------------------------------------------
|
| One-time, deterministic classification of legacy `achievement_report`
| rows (old-bio-lab) when re-deriving canonical `materials_used`.
|
| Keys are the STABLE primary key `achievement_report.id`. Description text
| is intentionally NOT used as a key because the same text recurs on many
| unrelated rows.
|
| Automatic classification rule (applied when a row id is not overridden):
|   - Rule A: TRIM(matNO) <> ''                       => material
|   - Rule B: TRIM(matNO) = '' AND qty > 0 AND desc   => material
|   - otherwise                                        => not a material
|
| These overrides were produced from a full read-only inspection of the
| 3,106 legacy rows (see the FINAL FEASIBILITY AUDIT).
|
*/

return [

    // Ambiguous rows (matNO empty, qty <= 0, description populated) that are
    // real spare parts / maintenance kits and MUST become materials.
    // qty is normalised to 1 for these (legacy qty was 0/absent).
    'material_ids' => [
        169, 259, 260, 262, 285, 286, 288, 304, 305, 310, 673, 679, 782, 788,
        802, 807, 808, 815, 832, 833, 845, 888, 889, 905, 946, 1084, 1165,
        1227, 1507, 1526, 1752, 1753, 1941, 1942, 1943, 1944, 1945, 1968, 1969,
        2284, 2346, 2689, 2690, 2747, 2832, 3038, 3126, 3133, 3154,
    ],

    // Rows that must NEVER become a material even though the automatic rule
    // would include them. Two categories:
    //   (a) problem/status/placeholder text mistakenly entered in the
    //       material fields (not an actual spare part).
    //   (b) obvious system test / junk data (gibberish matNO + gibberish
    //       description, and/or absurd quantities such as 800855).
    'not_material_ids' => [
        // (a) problem / status / placeholder text
        94, 113, 381, 692, 2070, 2071, 2072, 2080, 2081, 2082, 2083, 2084,
        2085, 2088, 2566, 2758, 3088,

        // (b) absurd-quantity test rows (qty far beyond any real quantity)
        228, 230, 352, 354, 357, 364, 385, 386, 425, 426, 855, 858, 860, 861,

        // (b) gibberish test cluster (matNO + description both meaningless)
        239, 353, 355, 356, 358, 359, 360, 361, 362, 363, 365, 366, 367, 369,
        370, 371, 372, 384, 387, 388, 394, 395, 396, 397, 398, 399, 400, 401,
        402, 406, 407, 408, 409, 410, 411, 412, 413, 420, 421, 422, 423, 424,
        429, 854, 856, 857, 859, 2086, 2087, 2089, 2759,
    ],

];
