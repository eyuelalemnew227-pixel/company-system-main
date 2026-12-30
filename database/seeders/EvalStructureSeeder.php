<?php

namespace Database\Seeders;

use App\Models\EvalPosition;
use App\Models\EvalUnit;
use Illuminate\Database\Seeder;

class EvalStructureSeeder extends Seeder
{
    public function run(): void
    {
        $executive = $this->unit('Executive Office', null, 'executive', 0);

        $gm = $this->position($executive, 'General Manager', null, 'company', 1, 0);
        $deputy = $this->position($executive, 'Deputy General Manager', $gm, 'company', 1, 1);

        $departments = [
            'Finance & Accounting' => [
                ['Finance & Accounting Director', null, 'department', 1],
                ['Controller', 'Finance & Accounting Director', 'department', 1],
                ['Financial Planning & Analysis', 'Finance & Accounting Director', 'department', 1],
                ['Accounts Payable', 'Controller', 'department', 1],
                ['General Ledger', 'Controller', 'department', 1],
                ['Accounts Receivable', 'Controller', 'department', 1],
                ['Financial Analyst', 'Financial Planning & Analysis', 'department', 2],
                ['Inventory', 'Accounts Payable', 'department', 2],
                ['Payable Senior', 'Accounts Payable', 'department', 1],
                ['Tax', 'Accounts Payable', 'department', 2],
                ['Bank Reconciliation', 'Accounts Receivable', 'department', 1],
                ['Revenue', 'Accounts Receivable', 'department', 2],
                ['Cashier', 'Payable Senior', 'department', 1],
                ['Check', 'Payable Senior', 'department', 1],
            ],
            'Coffee Roasting' => [
                ['Coffee Roasting Director', null, 'department', 1],
                ['Roaster', 'Coffee Roasting Director', 'department', 2],
                ['Storage', 'Coffee Roasting Director', 'department', 1],
                ['Packaging & Dispatch', 'Coffee Roasting Director', 'department', 1],
                ['Quality Control (Cupper)', 'Coffee Roasting Director', 'department', 1],
                ['Sorter', 'Coffee Roasting Director', 'department', 1],
            ],
            'Operations' => [
                ['Operations Director', null, 'department', 1],
                ['Regional Manager', 'Operations Director', 'department', 2],
                ['Branch Manager', 'Regional Manager', 'branch', null],
                ['Shift Supervisor', 'Branch Manager', 'branch', 2],
                ['Waiter', 'Shift Supervisor', 'branch', null],
                ['Cashier', 'Shift Supervisor', 'branch', null],
                ['Cleaner', 'Shift Supervisor', 'branch', null],
                ['Barista', 'Shift Supervisor', 'branch', null],
                ['Display', 'Shift Supervisor', 'branch', null],
                ['Fast Food', 'Shift Supervisor', 'branch', null],
            ],
            'Marketing' => [
                ['Marketing Director', null, 'department', 1],
                ['Research & Development', 'Marketing Director', 'department', 1],
                ['Digital Manager', 'Marketing Director', 'department', 1],
                ['Department Sales Officer', 'Marketing Director', 'department', null],
            ],
            'Logistics' => [
                ['Logistics Director', null, 'department', 1],
                ['Public Relations', 'Logistics Director', 'department', null],
                ['Fleet Supervisor', 'Logistics Director', 'department', 1],
                ['Maintenance Head', 'Logistics Director', 'department', 1],
                ['Maintenance Professional', 'Maintenance Head', 'department', null],
                ['Asset Management Head', 'Logistics Director', 'department', 1],
                ['Fixed Asset Controller', 'Asset Management Head', 'department', 1],
                ['Fixed Store Manager', 'Fixed Asset Controller', 'department', 1],
                ['Project Manager', 'Logistics Director', 'department', 1],
                ['Hygiene', 'Logistics Director', 'department', 1],
            ],
            'Technology' => [
                ['Technology Director', null, 'department', 1],
                ['Senior IT Specialist', 'Technology Director', 'department', 1],
                ['Hardware Specialist', 'Technology Director', 'department', 1],
                ['IT Specialist', 'Senior IT Specialist', 'department', null],
                ['Junior IT Specialist', 'IT Specialist', 'department', null],
            ],
            'Human Resources' => [
                ['Human Resources Director', null, 'department', 1],
                ['Talent & Acquisition Manager', 'Human Resources Director', 'department', 1],
                ['Talent & Acquisition Analyst', 'Talent & Acquisition Manager', 'department', 2],
                ['Compensation & Benefits Manager', 'Human Resources Director', 'department', 1],
                ['Compensation & Benefits Analyst', 'Compensation & Benefits Manager', 'department', 1],
                ['Employee Relations Manager', 'Human Resources Director', 'department', 1],
                ['Employee Relations Analyst', 'Employee Relations Manager', 'department', 2],
                ['Office Manager', 'Human Resources Director', 'department', 1],
                ['Office Janitor', 'Office Manager', 'department', null],
                ['Office Guard', 'Office Manager', 'department', null],
                ['Office Barista', 'Office Manager', 'department', 1],
            ],
            'Business Intelligence' => [
                ['Business Intelligence Director', null, 'department', 1],
                ['Lead Data Analyst', 'Business Intelligence Director', 'department', 1],
                ['Senior Data Analyst', 'Lead Data Analyst', 'department', 1],
                ['Data Analyst', 'Senior Data Analyst', 'department', null],
                ['Junior Data Analyst', 'Data Analyst', 'department', null],
            ],
            'Supply Chain' => [
                ['Supply Chain Director', null, 'department', 1],
                ['Local Purchasing', 'Supply Chain Director', 'department', 1],
                ['Fresh Bazaar Purchaser', 'Local Purchasing', 'department', 1],
                ['Assistant Purchaser', 'Local Purchasing', 'department', 1],
                ['Foreign Purchasing', 'Supply Chain Director', 'department', 1],
                ['Store Manager', 'Supply Chain Director', 'department', 1],
                ['Supervisor', 'Store Manager', 'department', 2],
                ['Dispatcher', 'Supervisor', 'department', null],
                ['Labor', 'Supervisor', 'department', null],
                ['Janitor', 'Supervisor', 'department', null],
            ],
            'Production' => [
                ['Production Director', null, 'department', 1],
                ['Store Manager', 'Production Director', 'department', 1],
                ['Sr. Cost Control Analyst', 'Production Director', 'department', 1],
                ['Jr. Cost Control Analyst', 'Sr. Cost Control Analyst', 'department', 1],
                ['Shift Manager', 'Production Director', 'department', 1],
                ['Baker / Chef', 'Shift Manager', 'department', null],
                ['Quality Assurance', 'Production Director', 'department', 1],
                ['Logistics Manager', 'Production Director', 'department', 1],
                ['Driver', 'Logistics Manager', 'department', null],
                ['Cleaners', 'Logistics Manager', 'department', null],
                ['Equipment Manager', 'Logistics Manager', 'department', null],
                ['Guard', 'Logistics Manager', 'department', null],
            ],
            'Food & Beverage Control' => [
                ['Food & Beverage Director', null, 'department', 1],
                ['Production Efficiency', 'Food & Beverage Director', 'department', 1],
                ['Cost Analyst', 'Food & Beverage Director', 'department', 1],
                ['Waste Reduction', 'Food & Beverage Director', 'department', 1],
            ],
            'Quality Assurance' => [
                ['Quality Assurance Director', null, 'department', 1],
                ['Mystery Shopper', 'Quality Assurance Director', 'department', null],
                ['Department Inspector', 'Quality Assurance Director', 'department', null],
            ],
            'Training & Development' => [
                ['Training & Development Director', null, 'department', 1],
                ['Training & Dev. Admin', 'Training & Development Director', 'department', 1],
                ['Department Champion', 'Training & Development Director', 'department', null],
            ],
        ];

        $sort = 1;
        foreach ($departments as $name => $positions) {
            $unitType = $name === 'Operations' ? 'operations' : 'department';
            $unit = $this->unit($name, $executive->id, $unitType, $sort++);
            $created = [];

            foreach ($positions as $index => [$title, $parentTitle, $scope, $max]) {
                $parent = $parentTitle ? ($created[$parentTitle] ?? null) : $deputy;
                $created[$title] = $this->position($unit, $title, $parent, $scope, $max, $index);
            }
        }
    }

    private function unit(string $name, ?int $parentId, string $type, int $sort): EvalUnit
    {
        return EvalUnit::updateOrCreate(
            ['name' => $name],
            [
                'parent_id' => $parentId,
                'unit_type' => $type,
                'sort_order' => $sort,
                'is_active' => true,
            ]
        );
    }

    private function position(EvalUnit $unit, string $title, ?EvalPosition $parent, string $scope, ?int $max, int $sort): EvalPosition
    {
        return EvalPosition::updateOrCreate(
            [
                'eval_unit_id' => $unit->id,
                'title' => $title,
            ],
            [
                'parent_position_id' => $parent?->id,
                'scope' => $scope,
                'max_incumbents' => $max,
                'sort_order' => $sort,
                'is_active' => true,
            ]
        );
    }
}
