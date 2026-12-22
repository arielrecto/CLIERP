<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\Role;
use App\Modules\Foundation\Services\CompanyProvisioner;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Local demo data only: one company and one administrator. */
    public function run(): void
    {
        $company = Company::first() ?? app(CompanyProvisioner::class)->create([
            'name' => 'Demo Cooperative', 'tax_class' => 'vat', 'currency' => 'PHP', 'timezone' => 'Asia/Manila', 'status' => 'active',
        ]);

        $admin = User::firstOrCreate(['email' => 'admin@clierp.test'], [
            'name' => 'Demo Admin', 'password' => 'password', 'is_active' => true,
        ]);
        $admin->forceFill(['email_verified_at' => now()])->save();
        $company->users()->syncWithoutDetaching([$admin->id]);
        $admin->roles()->syncWithoutDetaching([Role::where(['company_id' => $company->id, 'name' => 'Admin'])->value('id')]);
    }
}
