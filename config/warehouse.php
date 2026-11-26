<?php

/*
| Warehouse rules that the owner can switch in .env without changing code.
| The defaults follow the original spec; the owner's current .env turns stock counting off
| to enter old handwritten receipts (decision of 2026-11-26).
*/

return [
    /*
    | STOCK_LIMITS=true  (spec): an export cannot exceed warehouse stock and a return cannot exceed what the
    |                    team holds, checked at Submit and again at approval. Warehouse stock screens are shown.
    | STOCK_LIMITS=false: no stock limits at all (no opening stock needed). The warehouse stock screens and the
    |                    "stock on a date" report are hidden, because without imports they would show negatives.
    */
    'stock_limits' => (bool) env('STOCK_LIMITS', true),

    /*
    | COUNT_PENDING=false (spec): only Approved transactions count in stock, team holdings and reports.
    | COUNT_PENDING=true : Pending transactions count too, right after Submit. Approval stays available,
    |                      so a wrong entry can still be rejected, corrected and sent again.
    */
    'count_pending' => (bool) env('COUNT_PENDING', false),
];
