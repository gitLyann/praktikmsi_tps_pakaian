<?php

return [
    'sales_drop_percent' => 20,
    'critical_stock_threshold' => 5,
    'pending_restock_days' => 2,
    'max_filter_days' => 366,
    'top_products_limit' => 5,
    'daily_trend_max_days' => 90,
    // Ambang KPI (default; bisa dioverride target per periode di DB)
    'default_revenue_target' => 0,
    'default_transaction_target' => 0,
    'default_avg_order_value_target' => 0,
    'default_max_cancellation_rate' => 10.0, // persen
    'cancellation_spike_rate' => 20.0, // persen, dianggap lonjakan
    'pending_order_hours' => 24,
    'low_supplier_score' => 0.4, // skor V SAW di bawah ini = rendah (0..1)
];
