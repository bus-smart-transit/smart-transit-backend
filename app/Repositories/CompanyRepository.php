<?php

namespace App\Repositories;

use App\Models\Company;

/** Batch 46: bus companies. */
class CompanyRepository
{
    public function find(int $companyId): ?Company
    {
        return Company::find($companyId);
    }

    public function findByName(string $name): ?Company
    {
        return Company::whereRaw('LOWER(company_name) = ?', [mb_strtolower(trim($name))])->first();
    }

    public function create(string $name): Company
    {
        return Company::create(['company_name' => trim($name)]);
    }

    /**
     * 2026-11-29 (user): the companies a passenger can ride with (an active bus on an active route), by name, for the
     * trips lists' Bus company search.
     *
     * @return list<array{company_id: int, company_name: string}>
     */
    public function withActiveBuses(): array
    {
        return Company::query()
            ->whereIn('company_id', fn ($q) => $q->select('fleets.company_id')->from('fleets')
                ->join('fleets_routes', 'fleets_routes.fleet_id', '=', 'fleets.fleet_id')
                ->where('fleets.status', 'active')
                ->where('fleets_routes.status', 'active')
                ->whereNotNull('fleets.company_id'))
            ->orderBy('company_name')
            ->get(['company_id', 'company_name'])
            ->map(fn (Company $company) => ['company_id' => (int) $company->company_id, 'company_name' => (string) $company->company_name])
            ->all();
    }
}
