<?php

namespace App\Enums;

enum BusinessRole: string
{
    case Owner = 'owner';
    case BusinessAdmin = 'business_admin';
    case Manager = 'manager';
    case Accountant = 'accountant';
    case Cashier = 'cashier';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::BusinessAdmin => 'Business Admin',
            self::Manager => 'Manager',
            self::Accountant => 'Accountant',
            self::Cashier => 'Cashier',
            self::Staff => 'Staff',
        };
    }
}
