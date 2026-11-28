<?php

return [
    'customers' => ['name' => 'Customer Management', 'description' => 'Manage the business-wide customer directory.', 'category' => 'Customer operations', 'available' => true, 'workspace' => true, 'dependencies' => [], 'limit' => 'Customer records'],
    'branches' => ['name' => 'Multi-Branch Management', 'description' => 'Manage branch locations, status and the primary branch.', 'category' => 'Business operations', 'available' => true, 'workspace' => true, 'dependencies' => []],
    'website_cms' => ['name' => 'Website CMS', 'description' => 'Manage website content using the existing CMS policies.', 'category' => 'Website', 'available' => true, 'workspace' => false, 'dependencies' => []],
    'billing' => ['name' => 'Billing and GST Invoicing', 'description' => 'Manage items, sales invoices, payments and credit notes.', 'category' => 'Sales', 'available' => true, 'workspace' => true, 'dependencies' => ['customers']],
    'quotations' => ['name' => 'Quotations', 'description' => 'Prepare estimates and convert accepted quotations to invoice drafts.', 'category' => 'Sales', 'available' => true, 'workspace' => true, 'dependencies' => ['customers', 'billing']],
    'inventory' => ['name' => 'Inventory', 'description' => 'Manage tracked items, warehouses, stock movements and transfers.', 'category' => 'Operations', 'available' => true, 'workspace' => true, 'dependencies' => []],
    'purchases' => ['name' => 'Purchase Management', 'description' => 'Manage suppliers, purchase orders, receiving, invoices, payments and returns.', 'category' => 'Operations', 'available' => true, 'workspace' => true, 'dependencies' => ['inventory']],
    'pos' => ['name' => 'POS', 'description' => 'Run branch counters, checkout and cashier shifts.', 'category' => 'Sales', 'available' => true, 'workspace' => true, 'dependencies' => ['customers', 'billing', 'inventory']],
    'ecommerce' => ['name' => 'E-commerce', 'description' => 'Publish a storefront and manage online orders.', 'category' => 'Website', 'available' => true, 'workspace' => true, 'dependencies' => ['customers', 'billing', 'inventory']],
    'crm' => ['name' => 'CRM', 'description' => 'Manage leads, sales pipelines and customer activities.', 'category' => 'Customer operations', 'available' => true, 'workspace' => true, 'dependencies' => ['customers']],
    'accounting' => ['name' => 'Accounting', 'description' => 'Manage double-entry journals, cash and bank books, and financial reporting.', 'category' => 'Finance', 'available' => true, 'workspace' => true, 'dependencies' => []],
    'expenses' => ['name' => 'Expenses', 'description' => 'Approve operating expenses and post other income through Accounting.', 'category' => 'Finance', 'available' => true, 'workspace' => true, 'dependencies' => ['accounting']],
    'hr' => ['name' => 'HR', 'description' => 'Manage employees, attendance and leave.', 'category' => 'People', 'available' => true, 'workspace' => true, 'dependencies' => []],
    'hr_payroll' => ['name' => 'Payroll', 'description' => 'Process salaries, liabilities and payments.', 'category' => 'People', 'available' => true, 'workspace' => true, 'dependencies' => ['hr']],
    'erp' => ['name' => 'ERP', 'description' => 'Coordinate business operations and finance.', 'category' => 'Operations', 'available' => true, 'workspace' => true, 'dependencies' => []],
    'custom_modules' => ['name' => 'Custom Modules', 'description' => 'Business-specific integrations delivered as application code.', 'category' => 'Business operations', 'available' => false, 'dependencies' => []],
];
