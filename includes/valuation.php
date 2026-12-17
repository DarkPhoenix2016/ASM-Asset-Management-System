<?php
declare(strict_types=1);

/**
 * Dual Insurance Valuation Engine
 *
 * Calculates Actual Cash Value (Depreciated Value) via Straight-Line Depreciation:
 *   Annual Depreciation       = (Purchase Price - Salvage Value) / Useful Life Years
 *   Current Depreciated Value = max(Salvage Value, Purchase Price - (Annual Depreciation * Years Elapsed))
 *
 * Simultaneously exposes Current Replacement Value for insurers requesting Replacement Cost.
 */

/**
 * Calculate valuation metrics for a single asset array.
 *
 * @param array $asset Asset database row
 * @param DateTimeInterface|null $asOf Reference date (defaults to today)
 * @return array Valuation breakdown metrics
 */
function calculate_asset_valuation(array $asset, ?DateTimeInterface $asOf = null): array
{
    $purchasePrice    = max(0.0, (float) ($asset['purchase_price'] ?? 0));
    $salvageValue     = max(0.0, (float) ($asset['salvage_value'] ?? 0));
    $usefulLifeYears  = max(1, (int) ($asset['useful_life_years'] ?? 1));
    $replacementValue = max(0.0, (float) ($asset['current_replacement_value'] ?? 0));

    // Cap salvage value to purchase price for sensible straight-line math
    $effectiveSalvage = min($salvageValue, $purchasePrice);
    $depreciableBase  = max(0.0, $purchasePrice - $effectiveSalvage);
    $annualDep        = $depreciableBase / $usefulLifeYears;

    $asOfDate = $asOf ?? new DateTimeImmutable('today');
    $yearsElapsed = 0.0;

    if (!empty($asset['purchase_date'])) {
        try {
            $purchaseDate = new DateTimeImmutable((string) $asset['purchase_date']);
            if ($asOfDate > $purchaseDate) {
                $daysElapsed  = (int) $purchaseDate->diff($asOfDate)->days;
                $yearsElapsed = $daysElapsed / 365.25;
            }
        } catch (Throwable) {
            $yearsElapsed = 0.0;
        }
    }

    $rawDepreciated         = $purchasePrice - ($annualDep * $yearsElapsed);
    $depreciatedValue       = round(max($effectiveSalvage, $rawDepreciated), 2);
    $accumulatedDep         = round(max(0.0, $purchasePrice - $depreciatedValue), 2);
    $remainingLifeYears     = round(max(0.0, $usefulLifeYears - $yearsElapsed), 2);
    $depreciationPercent    = $depreciableBase > 0
        ? round(min(100.0, ($accumulatedDep / $depreciableBase) * 100), 1)
        : 0.0;
    $replacementGap         = round($replacementValue - $depreciatedValue, 2);

    return [
        'purchase_price'          => round($purchasePrice, 2),
        'salvage_value'           => round($effectiveSalvage, 2),
        'useful_life_years'       => $usefulLifeYears,
        'years_elapsed'           => round($yearsElapsed, 2),
        'remaining_life_years'    => $remainingLifeYears,
        'annual_depreciation'     => round($annualDep, 2),
        'accumulated_depreciation'=> $accumulatedDep,
        'depreciated_value'       => $depreciatedValue, // Actual Cash Value (ACV)
        'replacement_value'       => round($replacementValue, 2),
        'depreciation_percent'    => $depreciationPercent,
        'replacement_gap'         => $replacementGap,
    ];
}

/**
 * Enrich an asset row with computed valuation fields.
 */
function enrich_asset_with_valuation(array $asset, ?DateTimeInterface $asOf = null): array
{
    $val = calculate_asset_valuation($asset, $asOf);
    $asset['valuation']                 = $val;
    $asset['depreciated_value']         = $val['depreciated_value'];
    $asset['annual_depreciation']       = $val['annual_depreciation'];
    $asset['years_elapsed']             = $val['years_elapsed'];
    $asset['accumulated_depreciation']  = $val['accumulated_depreciation'];
    $asset['depreciation_percent']      = $val['depreciation_percent'];
    $asset['remaining_life_years']      = $val['remaining_life_years'];
    return $asset;
}

/**
 * Enrich a list of asset rows with valuation fields.
 */
function enrich_assets_with_valuation(array $assets, ?DateTimeInterface $asOf = null): array
{
    $refDate = $asOf ?? new DateTimeImmutable('today');
    return array_map(
        static fn(array $row): array => enrich_asset_with_valuation($row, $refDate),
        $assets
    );
}

/**
 * Summarize totals and category-wise valuation breakdown for a list of enriched assets.
 */
function summarize_asset_valuations(array $enrichedAssets): array
{
    $totals = [
        'count'             => 0,
        'active_count'      => 0,
        'repair_count'      => 0,
        'retired_count'     => 0,
        'disposed_count'    => 0,
        'purchase_price'    => 0.0,
        'depreciated_value' => 0.0,
        'replacement_value' => 0.0,
    ];

    $byCategory = [];

    foreach ($enrichedAssets as $asset) {
        $purchase    = (float) ($asset['purchase_price'] ?? 0);
        $depreciated = (float) ($asset['depreciated_value'] ?? 0);
        $replacement = (float) ($asset['current_replacement_value'] ?? 0);
        $status      = (string) ($asset['status'] ?? 'Active');

        $totals['count']++;
        $totals['purchase_price']    += $purchase;
        $totals['depreciated_value'] += $depreciated;
        $totals['replacement_value'] += $replacement;

        match ($status) {
            'Active'       => $totals['active_count']++,
            'Under Repair' => $totals['repair_count']++,
            'Retired'      => $totals['retired_count']++,
            'Disposed'     => $totals['disposed_count']++,
            default        => null,
        };

        $catId     = (int) ($asset['category_id'] ?? 0);
        $catName   = (string) ($asset['category_name'] ?? 'Uncategorized');
        $catPrefix = (string) ($asset['category_prefix'] ?? '');

        if (!isset($byCategory[$catId])) {
            $byCategory[$catId] = [
                'category_id'       => $catId,
                'category_name'     => $catName,
                'code_prefix'       => $catPrefix,
                'count'             => 0,
                'purchase_price'    => 0.0,
                'depreciated_value' => 0.0,
                'replacement_value' => 0.0,
            ];
        }

        $byCategory[$catId]['count']++;
        $byCategory[$catId]['purchase_price']    += $purchase;
        $byCategory[$catId]['depreciated_value'] += $depreciated;
        $byCategory[$catId]['replacement_value'] += $replacement;
    }

    // Round all financial sums cleanly
    $totals['purchase_price']    = round($totals['purchase_price'], 2);
    $totals['depreciated_value'] = round($totals['depreciated_value'], 2);
    $totals['replacement_value'] = round($totals['replacement_value'], 2);

    foreach ($byCategory as &$cat) {
        $cat['purchase_price']    = round($cat['purchase_price'], 2);
        $cat['depreciated_value'] = round($cat['depreciated_value'], 2);
        $cat['replacement_value'] = round($cat['replacement_value'], 2);
    }
    unset($cat);

    return [
        'totals'      => $totals,
        'by_category' => array_values($byCategory),
    ];
}
