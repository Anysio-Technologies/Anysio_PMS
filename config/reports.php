<?php

/** Limits of the Reports module. What a report may show is decided by the topics in App\Services\Reports\Topics. */
return [
    'rows_per_page' => 50,
    'print_rows' => 2000,
    'seconds' => 15,
    'max_columns' => 25,
    'max_filters' => 10,
    'max_charts' => 6,
    'max_reports' => 300,
];
