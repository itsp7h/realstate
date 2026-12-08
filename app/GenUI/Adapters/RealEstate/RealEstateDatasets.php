<?php

namespace App\GenUI\Adapters\RealEstate;

/**
 * The real-estate domain adapter: the only place GenUI knows about buildings,
 * tenants and invoices. Everything outside app/GenUI/Adapters is domain-free,
 * so another application registers its own adapter list instead.
 */
final class RealEstateDatasets
{
    /** @return list<class-string<\App\GenUI\Data\Dataset>> */
    public static function classes(): array
    {
        return [
            // populated by the dataset classes in this directory
        ];
    }
}
