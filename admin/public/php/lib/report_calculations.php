<?php

/**
 * Shared financial rules used by reports and stock usage analysis.
 * Keep these functions free of database/framework dependencies so they can be
 * tested with deterministic unit tests.
 */
function RollRock_calculate_nett_omzet($salesBase, $pb1, $serviceCharge, $fee)
{
    return (float)$salesBase - (float)$pb1 - (float)$serviceCharge - (float)$fee;
}

function RollRock_calculate_budget_sales_base($salesBase, $pb1, $serviceCharge, $fee, $includePb1 = false)
{
    return (float)$salesBase - ($includePb1 ? 0.0 : (float)$pb1) - (float)$serviceCharge - (float)$fee;
}

function RollRock_percentage_of($amount, $base)
{
    $base = (float)$base;
    return $base > 0 ? ((float)$amount / $base) * 100 : 0.0;
}

function RollRock_recent_purchase_start($dateEnd, $days)
{
    $days = (int)$days;
    if ($days < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$dateEnd)) return null;
    $date = DateTime::createFromFormat('!Y-m-d', (string)$dateEnd);
    if (!$date || $date->format('Y-m-d') !== $dateEnd) return null;
    $date->modify('-' . ($days - 1) . ' days');
    return $date->format('Y-m-d');
}

function RollRock_recent_purchase_sql_condition($column, $dateEnd, $days)
{
    $start = RollRock_recent_purchase_start($dateEnd, $days);
    if ($start === null || !preg_match('/^[A-Za-z0-9_.]+$/', (string)$column)) return '';
    return " AND NOT ($column >= '$start' AND $column <= '" . addslashes((string)$dateEnd) . "')";
}

function RollRock_is_recent_purchase($purchaseDate, $dateEnd, $days)
{
    $start = RollRock_recent_purchase_start($dateEnd, $days);
    if ($start === null) return false;
    $purchaseDate = substr((string)$purchaseDate, 0, 10);
    return $purchaseDate >= $start && $purchaseDate <= (string)$dateEnd;
}

function RollRock_stock_usage_value($startingStock, $purchase, $endingStock)
{
    return (float)$startingStock + (float)$purchase - (float)$endingStock;
}

