<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('plate', 20);
            $t->string('description', 120);
            $t->string('vehicle_type', 40)->nullable();
            $t->decimal('capacity_kg', 12, 2)->nullable();
            $t->string('driver', 120)->nullable();
            $t->string('status', 20)->default('available'); // available, on_trip, maintenance
            $t->unsignedInteger('odometer_km')->default(0);
            $t->date('next_service_date')->nullable();
            $t->string('service_note', 160)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'plate']);
        });

        Schema::create('deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->string('status', 20); // draft, ready, loading, in_transit, delivered, failed, cancelled
            $t->string('customer_name', 160);
            $t->string('address', 255);
            $t->string('phone', 40)->nullable();
            $t->string('reference', 60)->nullable();   // sales order number, or free text
            $t->string('source_type', 40)->nullable(); // lets Sales hand over its orders later
            $t->unsignedBigInteger('source_id')->nullable();
            $t->unsignedBigInteger('warehouse_id');    // Inventory's warehouse the goods leave from
            $t->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $t->string('driver', 120)->nullable();
            $t->date('scheduled_for');
            $t->string('scheduled_time', 5)->nullable();
            $t->decimal('weight_kg', 12, 2)->nullable();
            $t->string('notes', 255)->nullable();
            $t->string('failure_reason', 255)->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['company_id', 'number']);
            $t->index(['company_id', 'status']);
            $t->index(['company_id', 'scheduled_for']);
        });

        Schema::create('delivery_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('delivery_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->decimal('quantity', 15, 4); // base units
            $t->unique(['delivery_id', 'product_id']);
        });
    }
};
