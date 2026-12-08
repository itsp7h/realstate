<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Dataset;

/**
 * The real-estate domain adapter: the only place GenUI knows about buildings,
 * tenants and invoices. Everything outside app/GenUI/Adapters is domain-free,
 * so another application registers its own adapter list instead.
 */
final class RealEstateDatasets
{
    /** @return list<class-string<Dataset>> */
    public static function classes(): array
    {
        return [
            // portfolio.*
            PortfolioOverviewDataset::class,
            PortfolioBuildingsDataset::class,
            PortfolioUnitsDataset::class,
            PortfolioOccupancyDataset::class,
            PortfolioAssetsDataset::class,
            // leasing.*
            LeasingLeasesDataset::class,
            LeasingExpiriesDataset::class,
            LeasingTenantsDataset::class,
            LeasingTenantProfileDataset::class,
            // finance.* — Reports area
            FinancePnlMonthlyDataset::class,
            FinancePnlStatementDataset::class,
            FinancePnlByBuildingDataset::class,
            FinancePnlByTenantDataset::class,
            FinanceReceivablesAgingDataset::class,
            FinanceOutstandingByTenantDataset::class,
            FinanceTenantLedgerDataset::class,
            FinanceTenantBalancesDataset::class,
            FinanceRentScheduleDataset::class,
            FinanceCollectionsDataset::class,
            FinanceVatReturnDataset::class,
            // finance.* — Accounting area
            FinanceInvoicesDataset::class,
            FinancePaymentsDataset::class,
            FinanceExpensesByCategoryDataset::class,
            FinanceRevenueDataset::class,
            FinanceEwaBillsDataset::class,
            // maintenance.*
            MaintenanceRequestsDataset::class,
            MaintenanceSummaryDataset::class,
            // operations.*
            OperationsAttentionDataset::class,
        ];
    }
}
