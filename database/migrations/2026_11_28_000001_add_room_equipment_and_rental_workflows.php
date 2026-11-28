<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_equipment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->string('asset_code', 60)->unique();
            $table->string('name', 150);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('condition', 20)->default('good');
            $table->string('serial_number', 100)->nullable();
            $table->date('purchased_on')->nullable();
            $table->date('warranty_until')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['room_id', 'condition']);
        });
        Schema::table('maintenance_tickets', function (Blueprint $table) {
            $table->foreignId('room_equipment_id')->nullable()->constrained('room_equipment')->restrictOnDelete();
        });
        Schema::create('room_equipment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_equipment_id')->constrained('room_equipment')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('maintenance_ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);
            $table->json('before')->nullable();
            $table->json('after');
            $table->text('note')->nullable();
            $table->timestamps();
        });
        Schema::create('contract_residents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->string('full_name', 150);
            $table->string('phone', 25)->nullable();
            $table->date('birthday')->nullable();
            $table->string('relationship', 100)->nullable();
            $table->date('moved_in_on');
            $table->date('moved_out_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['contract_id', 'moved_out_on']);
        });
        Schema::create('contract_resident_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_resident_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('before')->nullable();
            $table->json('after');
            $table->timestamps();
        });
        Schema::create('contract_renewals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('previous_end_date');
            $table->decimal('previous_monthly_price', 12, 0);
            $table->date('requested_end_date');
            $table->text('tenant_note')->nullable();
            $table->string('status', 20)->default('pending');
            $table->date('new_end_date')->nullable();
            $table->date('effective_on')->nullable();
            $table->decimal('new_monthly_price', 12, 0)->nullable();
            $table->text('admin_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['contract_id', 'status']);
        });
        Schema::create('room_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->foreignId('supersedes_id')->nullable()->constrained('room_handovers')->restrictOnDelete();
            $table->string('kind', 20);
            $table->date('handover_on');
            $table->string('status', 25)->default('draft');
            $table->decimal('electricity_value', 10, 2)->default(0);
            $table->decimal('water_value', 10, 2)->default(0);
            $table->json('snapshot');
            $table->string('inventory_hash', 64);
            $table->string('digest', 64)->nullable();
            $table->text('notes')->nullable();
            $table->text('tenant_response')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('admin_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('tenant_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('admin_confirmed_at')->nullable();
            $table->timestamp('tenant_confirmed_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
            $table->index(['contract_id', 'kind', 'status']);
        });
        Schema::create('room_handover_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_handover_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 50);
            $table->string('sha256', 64);
            $table->timestamps();
        });
        Schema::table('contract_settlements', function (Blueprint $table) {
            $table->foreignId('handover_id')->nullable()->constrained('room_handovers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contract_settlements', fn (Blueprint $table) => $table->dropConstrainedForeignId('handover_id'));
        Schema::dropIfExists('room_handover_photos');
        Schema::dropIfExists('room_handovers');
        Schema::dropIfExists('contract_renewals');
        Schema::dropIfExists('contract_resident_changes');
        Schema::dropIfExists('contract_residents');
        Schema::dropIfExists('room_equipment_events');
        Schema::table('maintenance_tickets', fn (Blueprint $table) => $table->dropConstrainedForeignId('room_equipment_id'));
        Schema::dropIfExists('room_equipment');
    }
};
