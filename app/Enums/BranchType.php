<?php

namespace App\Enums;

enum BranchType: string
{
    case HeadOffice = 'head_office';
    case RetailStore = 'retail_store';
    case Office = 'office';
    case Warehouse = 'warehouse';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::HeadOffice => 'Head Office',
            self::RetailStore => 'Retail Store',
            self::Office => 'Office',
            self::Warehouse => 'Warehouse',
            self::Other => 'Other',
        };
    }
}
