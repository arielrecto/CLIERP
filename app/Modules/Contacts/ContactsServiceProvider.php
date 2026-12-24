<?php

namespace App\Modules\Contacts;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Services\ContactBook;
use App\Modules\Foundation\Contracts\ContactDirectory;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Services\Deletions;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\ModuleDefinition;
use Illuminate\Support\ServiceProvider;

/** One address book for customers, vendors and members. Needs only Foundation. */
class ContactsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ContactDirectory::class, ContactBook::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->app->make(Attachables::class)->register('contact', Contact::class, 'contacts.contacts.view', 'contacts.contacts.configure');
        $this->app->make(Deletions::class)->allow('contact', '/contacts');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'contacts',
            name: 'Contacts',
            group: 'Operations',
            icon: 'contact',
            navigation: [['title' => 'Contacts', 'icon' => 'contact', 'href' => '/contacts', 'permission' => 'contacts.contacts.view']],
            permissions: ['contacts.contacts.view', 'contacts.contacts.create', 'contacts.contacts.configure'],
        ));
    }
}
