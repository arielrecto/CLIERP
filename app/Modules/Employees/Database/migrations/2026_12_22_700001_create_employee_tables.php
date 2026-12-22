<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('division')->nullable();
            $t->foreignId('manager_id')->nullable(); // an employee; no foreign key because employees point back at departments
            $t->unsignedSmallInteger('open_positions')->default(0);
            $t->text('responsibilities')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 20);
            $t->string('name');
            $t->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $t->string('job_title')->nullable();
            $t->string('employment_type', 14)->default('regular'); // regular, probationary, contractual, project
            $t->string('status', 12)->default('active'); // active, on_leave, resigned
            $t->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->date('hired_on');
            $t->date('separated_on')->nullable();
            $t->string('work_location')->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 40)->nullable();
            $t->json('tags')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // Personal
            $t->date('birth_date')->nullable();
            $t->string('civil_status', 12)->nullable();
            $t->string('address')->nullable();
            $t->string('emergency_name')->nullable();
            $t->string('emergency_relation')->nullable();
            $t->string('emergency_phone', 40)->nullable();
            // Payroll (shown only to people who may see pay)
            $t->decimal('monthly_wage', 15, 2)->default(0);
            $t->string('tin', 20)->nullable();
            $t->string('sss_no', 20)->nullable();
            $t->string('philhealth_no', 20)->nullable();
            $t->string('pagibig_no', 20)->nullable();
            $t->string('bank_account', 60)->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'code']);
            $t->index(['company_id', 'department_id']);
        });

        // Resume, skills and certifications share one table because they are all "a line on the profile".
        Schema::create('employee_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->string('kind', 14); // experience, education, skill, certification
            $t->string('title');
            $t->string('organization')->nullable(); // employer, school, issuer or skill group
            $t->string('period', 40)->nullable(); // "2017 – now", or the year a certificate was issued
            $t->string('detail')->nullable();
            $t->unsignedTinyInteger('level')->nullable(); // skills only, 0 to 100
            $t->timestamps();
            $t->index(['employee_id', 'kind']);
        });
    }
};
