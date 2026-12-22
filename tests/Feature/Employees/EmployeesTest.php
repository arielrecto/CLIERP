<?php

namespace Tests\Feature\Employees;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Employees\Models\Department;
use App\Modules\Employees\Models\Employee;
use App\Modules\Employees\Services\Contributions;
use App\Modules\Foundation\Contracts\EmployeeDirectory;
use App\Modules\Sales\Models\Salesperson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class EmployeesTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    private function setUpCompany(): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'employees');

        return [$company, $this->userWithRole($company)];
    }

    private function hire($admin, string $name, array $extra = []): Employee
    {
        $this->actingAs($admin)->post('/employees', ['name' => $name, 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-03-02'] + $extra)->assertRedirect()->assertSessionHasNoErrors();

        return Employee::withoutGlobalScopes()->where('name', $name)->firstOrFail();
    }

    public function test_employees_get_numbers_in_order_and_appear_in_department_counts(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $this->actingAs($admin)->post('/employees/departments', ['name' => 'Accounting', 'division' => 'Finance', 'open_positions' => 1, 'responsibilities' => 'Books'])->assertSessionHasNoErrors();
        $dept = Department::withoutGlobalScopes()->firstOrFail();

        $maria = $this->hire($admin, 'Maria Santos', ['department_id' => $dept->id, 'job_title' => 'Senior accountant']);
        $jose = $this->hire($admin, 'Jose Reyes', ['department_id' => $dept->id]);
        $this->assertSame('EMP-0001', $maria->code);
        $this->assertSame('EMP-0002', $jose->code);

        $this->actingAs($admin)->put("/employees/departments/{$dept->id}", ['name' => 'Accounting', 'manager_id' => $maria->id, 'open_positions' => 2])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/employees/departments')->assertOk()->assertInertia(fn (Assert $p) => $p->component('employees/Departments')
            ->where('kpis.departments', 1)->where('kpis.employees', 2)->where('kpis.open_positions', 2)->where('kpis.largest', 'Accounting')
            ->where('departments.0.manager', 'Maria Santos')->where('departments.0.head', 2));

        $this->actingAs($admin)->put("/employees/{$jose->id}", ['name' => 'Jose Reyes', 'employment_type' => 'regular', 'status' => 'on_leave', 'hired_on' => '2020-03-02'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/employees')->assertOk()->assertInertia(fn (Assert $p) => $p->where('kpis.employees', 2)->where('kpis.on_leave', 1)->where('employees.total', 2));
        $this->actingAs($admin)->get('/employees?department='.$dept->id.'&q=maria')->assertInertia(fn (Assert $p) => $p->where('employees.total', 1));
    }

    public function test_profile_keeps_resume_skills_and_certificates(): void
    {
        [, $admin] = $this->setUpCompany();
        $maria = $this->hire($admin, 'Maria Santos');
        $this->actingAs($admin)->post("/employees/{$maria->id}/entries", ['kind' => 'experience', 'title' => 'Senior accountant', 'organization' => 'Bukid Coop', 'period' => '2017 – now'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/employees/{$maria->id}/entries", ['kind' => 'skill', 'title' => 'Philippine tax', 'level' => 85])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/employees/{$maria->id}/entries", ['kind' => 'certification', 'title' => 'CPA', 'organization' => 'PRC', 'period' => '2013', 'level' => 50])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/employees/{$maria->id}/entries", ['kind' => 'hobby', 'title' => 'Chess'])->assertSessionHasErrors('kind');

        $this->actingAs($admin)->get("/employees/{$maria->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('employees/Profile')
            ->has('entries', 3)->where('entries.0.kind', fn ($k) => in_array($k, ['experience', 'skill', 'certification'], true)));
        $this->assertNull($maria->entries()->where('kind', 'certification')->firstOrFail()->level, 'only skills carry a level');

        $skill = $maria->entries()->where('kind', 'skill')->firstOrFail();
        $this->actingAs($admin)->delete("/employees/{$maria->id}/entries/{$skill->id}")->assertRedirect();
        $this->assertSame(2, $maria->entries()->count());
    }

    public function test_pay_and_government_numbers_are_hidden_from_people_who_cannot_see_pay(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $maria = $this->hire($admin, 'Maria Santos', ['monthly_wage' => '42000', 'sss_no' => '34-1234567-8']);
        $this->assertSame('42000.00', $maria->monthly_wage);

        $this->actingAs($admin)->get("/employees/{$maria->id}")->assertInertia(fn (Assert $p) => $p->where('employee.can_see_pay', true)->where('employee.monthly_wage', '42000.00')->where('employee.sss_no', '34-1234567-8')
            ->where('contributions.sss', '1750.00')->where('contributions.pagibig', '200.00')->where('contributions.philhealth', '1050.00'));

        $clerk = $this->userWithPermissions($company, ['employees.employees.view', 'employees.employees.manage']);
        $this->actingAs($clerk)->get("/employees/{$maria->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('employee.can_see_pay', false)->missing('employee.monthly_wage')->missing('employee.sss_no')->where('contributions', null));

        // An HR clerk who cannot manage payroll data cannot change it either, even by sending the fields.
        $this->actingAs($clerk)->put("/employees/{$maria->id}", ['name' => 'Maria Santos', 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-03-02', 'monthly_wage' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('42000.00', $maria->fresh()->monthly_wage);

        $viewer = $this->userWithPermissions($company, ['employees.employees.view']);
        $this->actingAs($viewer)->put("/employees/{$maria->id}", ['name' => 'X', 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-03-02'])->assertForbidden();
    }

    public function test_contribution_estimates_follow_floors_and_ceilings(): void
    {
        $c = app(Contributions::class);
        $this->assertSame(['sss' => '0.00', 'philhealth' => '0.00', 'pagibig' => '0.00'], $c->estimate('0'));
        $this->assertSame(['sss' => '250.00', 'philhealth' => '250.00', 'pagibig' => '100.00'], $c->estimate('5000'));
        $this->assertSame(['sss' => '1750.00', 'philhealth' => '2500.00', 'pagibig' => '200.00'], $c->estimate('100000'));
        $this->assertSame('1750.00', $c->estimate('250000')['sss']);
    }

    public function test_a_user_account_can_be_linked_to_one_employee_only(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $worker = User::factory()->create();
        $company->users()->attach($worker->id);
        $outsider = User::factory()->create();

        $maria = $this->hire($admin, 'Maria Santos', ['user_id' => $worker->id]);
        $this->assertSame($worker->id, $maria->user_id);
        $this->actingAs($admin)->post('/employees', ['name' => 'Jose', 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-01-01', 'user_id' => $worker->id])->assertSessionHasErrors('user_id');
        $this->actingAs($admin)->post('/employees', ['name' => 'Jose', 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-01-01', 'user_id' => $outsider->id])->assertSessionHasErrors('user_id');
        $this->actingAs($admin)->get('/employees')->assertInertia(fn (Assert $p) => $p->where('kpis.with_access', 1));
    }

    public function test_an_employee_cannot_manage_themselves_and_resigning_stamps_the_date(): void
    {
        [, $admin] = $this->setUpCompany();
        $maria = $this->hire($admin, 'Maria Santos');
        $this->actingAs($admin)->put("/employees/{$maria->id}", ['name' => 'Maria Santos', 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-03-02', 'manager_id' => $maria->id])->assertSessionHasErrors('manager_id');
        $this->actingAs($admin)->put("/employees/{$maria->id}", ['name' => 'Maria Santos', 'employment_type' => 'regular', 'status' => 'resigned', 'hired_on' => '2020-03-02'])->assertSessionHasNoErrors();
        $this->assertNotNull($maria->fresh()->separated_on);
        $this->actingAs($admin)->get('/employees')->assertInertia(fn (Assert $p) => $p->where('kpis.employees', 0));
    }

    public function test_another_company_cannot_see_or_use_these_records(): void
    {
        [, $admin] = $this->setUpCompany();
        $maria = $this->hire($admin, 'Maria Santos');

        $other = $this->makeCompany('Other Coop');
        $this->enableModules($other, 'employees');
        $stranger = $this->userWithRole($other);
        $this->actingAs($stranger)->get("/employees/{$maria->id}")->assertNotFound();
        $this->actingAs($stranger)->get('/employees')->assertInertia(fn (Assert $p) => $p->where('employees.total', 0));
        $this->actingAs($stranger)->post('/employees', ['name' => 'Spy', 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-01-01', 'manager_id' => $maria->id])->assertSessionHasErrors('manager_id');
    }

    public function test_sales_can_credit_an_employee_through_the_directory_and_works_without_employees(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts', 'products', 'sales');
        $admin = $this->userWithRole($company);

        // Employees is off: the directory is empty, so Sales shows no employee picker and still takes a plain name.
        $this->assertFalse(app(EmployeeDirectory::class)->enabledFor($company));
        $this->assertSame([], app(EmployeeDirectory::class)->active($company));
        $this->actingAs($admin)->get('/sales/salespeople')->assertOk()->assertInertia(fn (Assert $p) => $p->where('employees', []));
        $this->actingAs($admin)->post('/sales/salespeople', ['name' => 'Walk-in rep', 'employee_id' => 999])->assertSessionHasErrors('employee_id');
        $this->actingAs($admin)->post('/sales/salespeople', ['name' => 'Walk-in rep'])->assertSessionHasNoErrors();

        $this->enableModules($company, 'employees');
        $jenny = $this->hire($admin, 'Jenny Ocampo', ['job_title' => 'Key account manager']);
        $this->assertSame([['id' => $jenny->id, 'code' => 'EMP-0001', 'name' => 'Jenny Ocampo', 'position' => 'Key account manager']], app(EmployeeDirectory::class)->active($company));
        $this->actingAs($admin)->get('/sales/salespeople')->assertInertia(fn (Assert $p) => $p->has('employees', 1));

        // The name is optional when an employee is chosen.
        $this->actingAs($admin)->post('/sales/salespeople', ['employee_id' => $jenny->id, 'name' => ''])->assertSessionHasNoErrors();
        $person = Salesperson::withoutGlobalScopes()->where('employee_id', $jenny->id)->firstOrFail();
        $this->assertSame('Jenny Ocampo', $person->name);

        // A resigned employee drops out of the list.
        $this->actingAs($admin)->put("/employees/{$jenny->id}", ['name' => 'Jenny Ocampo', 'employment_type' => 'regular', 'status' => 'resigned', 'hired_on' => '2020-03-02'])->assertSessionHasNoErrors();
        $this->assertSame([], app(EmployeeDirectory::class)->active($company));
    }

    public function test_an_employee_can_be_linked_to_a_contact_and_contacts_shows_the_employee(): void
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'contacts');
        $admin = $this->userWithRole($company);
        $contact = Contact::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Maria Santos', 'kind' => 'person', 'is_active' => true, 'credit_limit' => 0]);
        $other = Contact::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Walk-in', 'kind' => 'person', 'is_active' => true, 'credit_limit' => 0]);

        // Employees is off: Contacts works and shows no employee.
        $this->actingAs($admin)->get('/contacts')->assertOk()->assertInertia(fn (Assert $p) => $p->where('contacts.data.0.employee', null));

        $this->enableModules($company, 'employees');
        $maria = $this->hire($admin, 'Maria Santos', ['contact_id' => $contact->id]);
        $this->assertSame($contact->id, $maria->contact_id);
        $this->actingAs($admin)->post('/employees', ['name' => 'Dup', 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-01-01', 'contact_id' => $contact->id])->assertSessionHasErrors('contact_id');
        $this->actingAs($admin)->post('/employees', ['name' => 'Bad', 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-01-01', 'contact_id' => 99999])->assertSessionHasErrors('contact_id');

        $this->actingAs($admin)->get("/employees/{$maria->id}")->assertInertia(fn (Assert $p) => $p->where('employee.contact_id', $contact->id)->where('options.contacts_enabled', true)->has('options.contacts', 2));
        $this->actingAs($admin)->get('/contacts')->assertInertia(fn (Assert $p) => $p->where('contacts.data', fn ($rows) => collect($rows)->firstWhere('id', $contact->id)['employee']['code'] === 'EMP-0001' && collect($rows)->firstWhere('id', $other->id)['employee'] === null));
    }

    public function test_employees_work_without_contacts(): void
    {
        [$company, $admin] = $this->setUpCompany();
        $this->actingAs($admin)->post('/employees', ['name' => 'Solo', 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-01-01', 'contact_id' => 1])->assertSessionHasErrors('contact_id');
        $maria = $this->hire($admin, 'Maria Santos');
        $this->actingAs($admin)->get("/employees/{$maria->id}")->assertInertia(fn (Assert $p) => $p->where('options.contacts_enabled', false)->where('options.contacts', []));
    }

    public function test_the_hr_role_manages_employees_but_not_other_modules(): void
    {
        [$company] = $this->setUpCompany();
        $hr = $this->userWithRole($company, 'HR');
        $this->actingAs($hr)->get('/employees')->assertOk();
        $this->actingAs($hr)->get('/employees/departments')->assertOk();
        $this->actingAs($hr)->get('/foundation/companies')->assertForbidden();
    }

    public function test_module_is_closed_when_not_enabled(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);
        $this->actingAs($admin)->get('/employees')->assertNotFound();
    }
}
