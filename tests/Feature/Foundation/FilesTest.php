<?php

namespace Tests\Feature\Foundation;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Employees\Models\Employee;
use App\Modules\Foundation\Models\File;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

/** One files table, linked to any record by a polymorphic relation. */
class FilesTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    public function test_one_files_table_serves_images_of_different_record_types(): void
    {
        Storage::fake('local');
        $company = $this->makeCompany();
        $this->enableModules($company, 'employees');
        $admin = $this->userWithRole($company);
        $this->actingAs($admin)->post('/employees', ['name' => 'Maria Santos', 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-03-02'])->assertSessionHasNoErrors();
        $maria = Employee::withoutGlobalScopes()->firstOrFail();
        $contact = Contact::withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Mabini Grocers', 'kind' => 'company', 'is_customer' => true]);

        $this->post('/foundation/files', ['type' => 'employee', 'id' => $maria->id, 'collection' => 'image', 'file' => UploadedFile::fake()->image('maria.png')])->assertSessionHasNoErrors();
        $this->post('/foundation/files', ['type' => 'contact', 'id' => $contact->id, 'collection' => 'image', 'file' => UploadedFile::fake()->image('logo.jpg')])->assertSessionHasNoErrors();
        $this->assertSame(2, File::withoutGlobalScopes()->count());
        $this->assertSame($maria->id, File::withoutGlobalScopes()->where('attachable_type', 'employee')->firstOrFail()->attachable->id);

        // The owner page carries its picture, and the picture can be fetched.
        $url = $maria->fresh()->imageData()['url'];
        $this->get("/employees/{$maria->id}")->assertInertia(fn (Assert $p) => $p->where('employee.image.url', $url));
        $this->get($url)->assertOk();

        // A new picture replaces the old one.
        $this->post('/foundation/files', ['type' => 'employee', 'id' => $maria->id, 'collection' => 'image', 'file' => UploadedFile::fake()->image('maria2.png')])->assertSessionHasNoErrors();
        $this->assertSame(1, File::withoutGlobalScopes()->where('attachable_type', 'employee')->count());

        // Documents pile up; removing one removes the stored file.
        $this->post('/foundation/files', ['type' => 'employee', 'id' => $maria->id, 'collection' => 'documents', 'file' => UploadedFile::fake()->create('contract.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
        $doc = File::withoutGlobalScopes()->where('collection', 'documents')->firstOrFail();
        Storage::disk('local')->assertExists($doc->path);
        $this->delete("/foundation/files/{$doc->id}")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($doc->path);
    }

    public function test_uploads_are_checked_and_follow_the_owner_permissions(): void
    {
        Storage::fake('local');
        $company = $this->makeCompany();
        $this->enableModules($company, 'employees');
        $admin = $this->userWithRole($company);
        $viewer = $this->userWithPermissions($company, ['employees.employees.view']);
        $this->actingAs($admin)->post('/employees', ['name' => 'Jose Reyes', 'employment_type' => 'regular', 'status' => 'active', 'hired_on' => '2020-03-02'])->assertSessionHasNoErrors();
        $jose = Employee::withoutGlobalScopes()->firstOrFail();

        $this->post('/foundation/files', ['type' => 'employee', 'id' => $jose->id, 'collection' => 'image', 'file' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('file');
        $this->post('/foundation/files', ['type' => 'nothing', 'id' => 1, 'collection' => 'image', 'file' => UploadedFile::fake()->image('a.png')])->assertSessionHasErrors('type');
        $this->post('/foundation/files', ['type' => 'employee', 'id' => 9999, 'collection' => 'image', 'file' => UploadedFile::fake()->image('a.png')])->assertNotFound();

        $this->actingAs($viewer)->post('/foundation/files', ['type' => 'employee', 'id' => $jose->id, 'collection' => 'image', 'file' => UploadedFile::fake()->image('a.png')])->assertForbidden();
        $this->actingAs($admin)->post('/foundation/files', ['type' => 'employee', 'id' => $jose->id, 'collection' => 'image', 'file' => UploadedFile::fake()->image('a.png')])->assertSessionHasNoErrors();
        $file = File::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($viewer)->delete("/foundation/files/{$file->id}")->assertForbidden();
    }
}
