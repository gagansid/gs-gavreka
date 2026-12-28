<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function audit(Blueprint $t): void
    {
        $t->timestamps();
        $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        $t->softDeletes();
    }

    public function up(): void
    {
        Schema::create('payment_gateways', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('code', 60)->unique();
            $t->string('driver', 40)->index();
            $t->json('name');
            $t->json('description')->nullable();
            $t->string('mode', 20)->default('sandbox');
            $t->boolean('is_active')->default(false);
            $t->boolean('is_default')->default(false);
            $t->integer('sort_order')->default(0);
            $t->json('supported_currencies')->nullable();
            $t->json('enabled_channels')->nullable();

            // Sandbox credentials (secrets stored via Laravel encrypted casts)
            $t->string('sandbox_merchant_id', 120)->nullable();
            $t->text('sandbox_client_key')->nullable();
            $t->text('sandbox_server_key')->nullable();
            $t->text('sandbox_webhook_secret')->nullable();
            $t->text('sandbox_extra_config')->nullable();

            // Production credentials (secrets stored via Laravel encrypted casts)
            $t->string('production_merchant_id', 120)->nullable();
            $t->text('production_client_key')->nullable();
            $t->text('production_server_key')->nullable();
            $t->text('production_webhook_secret')->nullable();
            $t->text('production_extra_config')->nullable();

            $t->timestamp('last_tested_at')->nullable();
            $t->string('last_test_mode', 20)->nullable();
            $t->string('last_test_status', 20)->nullable();
            $t->string('last_test_message', 255)->nullable();

            $this->audit($t);

            $t->index(['is_active', 'sort_order'], 'pg_active_sort_idx');
            $t->index(['driver', 'is_active'], 'pg_driver_active_idx');
        });

        Schema::create('client_payment_terms', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $t->foreignUuid('client_milestone_id')->nullable()->constrained('client_milestones')->nullOnDelete();
            $t->string('invoice_number', 40)->unique();
            $t->string('receipt_number', 40)->nullable()->unique();
            $t->string('title');
            $t->text('description')->nullable();
            $t->integer('sort_order')->default(0);
            $t->decimal('percentage', 5, 2)->nullable();
            $t->bigInteger('amount');
            $t->string('currency', 3)->default('IDR');
            $t->timestamp('issued_at');
            $t->date('due_date')->nullable();
            $t->foreignUuid('payment_status_id')->constrained('client_payment_statuses')->restrictOnDelete();
            $t->timestamp('paid_at')->nullable();
            $t->string('paid_mode', 20)->nullable();
            $t->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('payment_gateway_id')->nullable()->constrained('payment_gateways')->restrictOnDelete();
            $t->timestamp('refunded_at')->nullable();
            $t->text('refund_reason')->nullable();

            $this->audit($t);

            $t->index(['client_project_id', 'sort_order'], 'cpt_project_sort_idx');
            $t->index(['payment_status_id', 'due_date'], 'cpt_status_due_idx');
            $t->index(['paid_mode', 'paid_at'], 'cpt_paid_mode_idx');
        });

        Schema::create('client_payment_transactions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_payment_term_id')->constrained('client_payment_terms')->cascadeOnDelete();
            $t->foreignUuid('payment_gateway_id')->constrained('payment_gateways')->restrictOnDelete();
            $t->foreignUuid('initiated_by')->constrained('users')->restrictOnDelete();
            $t->string('order_id', 80)->unique();
            $t->string('driver', 40);
            $t->string('mode', 20);
            $t->bigInteger('amount');
            $t->string('currency', 3);
            $t->string('status', 30)->default('pending');
            $t->string('provider_reference', 120)->nullable();
            $t->string('payment_channel', 60)->nullable();
            $t->text('checkout_url')->nullable();
            $t->text('snap_token')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->json('raw_response_summary')->nullable();

            $this->audit($t);

            $t->index(['client_payment_term_id', 'status'], 'cptx_term_status_idx');
            $t->index(['payment_gateway_id', 'mode', 'status'], 'cptx_gateway_mode_status_idx');
            $t->index(['driver', 'provider_reference'], 'cptx_driver_ref_idx');
        });

        Schema::create('client_payment_submissions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_payment_term_id')->constrained('client_payment_terms')->cascadeOnDelete();
            $t->foreignUuid('payment_gateway_id')->nullable()->constrained('payment_gateways')->nullOnDelete();
            $t->foreignUuid('submitted_by')->constrained('users')->restrictOnDelete();
            $t->bigInteger('transfer_amount');
            $t->date('transfer_date');
            $t->string('sender_bank_name', 120);
            $t->string('sender_account_name', 120);
            $t->text('reference_note')->nullable();
            $t->string('review_status', 20)->default('pending');
            $t->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->text('rejection_reason')->nullable();

            $this->audit($t);

            $t->index(['client_payment_term_id', 'review_status'], 'cps_term_review_idx');
            $t->index(['review_status', 'created_at'], 'cps_review_created_idx');
        });

        Schema::create('client_payment_webhook_logs', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('payment_gateway_id')->nullable()->constrained('payment_gateways')->nullOnDelete();
            // Explicit name: the generated one exceeds MySQL's 64-character identifier limit.
            $t->foreignUuid('client_payment_transaction_id')->nullable()->constrained('client_payment_transactions', indexName: 'client_payment_webhook_logs_transaction_foreign')->nullOnDelete();
            $t->string('driver', 40);
            $t->string('mode', 20)->nullable();
            $t->string('event_type', 60)->nullable();
            $t->string('external_order_id', 100)->nullable();
            $t->boolean('signature_valid')->default(false);
            $t->string('processing_status', 30);
            $t->unsignedSmallInteger('http_status');
            $t->json('sanitized_payload')->nullable();
            $t->string('error_message', 255)->nullable();
            $t->timestamp('received_at');

            $t->index(['payment_gateway_id', 'received_at'], 'cpwl_gateway_received_idx');
            $t->index(['external_order_id', 'received_at'], 'cpwl_order_received_idx');
            $t->index(['processing_status', 'received_at'], 'cpwl_status_received_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_payment_webhook_logs');
        Schema::dropIfExists('client_payment_submissions');
        Schema::dropIfExists('client_payment_transactions');
        Schema::dropIfExists('client_payment_terms');
        Schema::dropIfExists('payment_gateways');
    }
};
