<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);
            $table->string('description', 255)->nullable();
            $table->unsignedInteger('price_cents')->default(0);
            $table->string('billing_cycle', 20)->nullable(); // MONTHLY | YEARLY | null (grátis/avulso)
            $table->string('kind', 20)->default('subscription'); // free | subscription | one_time
            $table->json('limits');    // max_events_month, max_participants, max_active_events
            $table->json('features');  // advanced_report, balanced_draw, export_stats, no_ads, private_events
            $table->unsignedSmallInteger('duration_days')->default(30); // validade de pagamentos avulsos
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->boolean('highlight')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('asaas_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('asaas_customer_id', 40)->unique();
            $table->string('environment', 12);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('asaas_subscription_id', 40)->nullable()->unique();
            $table->string('billing_type', 20); // PIX | BOLETO | CREDIT_CARD | UNDEFINED
            $table->unsignedInteger('value_cents');
            $table->string('cycle', 20);
            $table->string('status', 20)->default('pending')->index(); // pending|active|overdue|cancelled|expired
            $table->date('next_due_date')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->string('environment', 12);
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // usado como externalReference no Asaas
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('asaas_payment_id', 40)->nullable()->unique();
            $table->string('asaas_customer_id', 40)->nullable()->index();
            $table->string('idempotency_key', 80)->unique();
            $table->string('billing_type', 20);
            $table->unsignedInteger('value_cents');
            $table->unsignedInteger('net_value_cents')->nullable();
            $table->unsignedInteger('fee_cents')->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending|confirmed|received|overdue|refunded|cancelled|failed
            $table->string('asaas_status', 40)->nullable();
            $table->string('description', 255)->nullable();
            $table->date('due_date')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->string('invoice_url', 500)->nullable();
            $table->string('bank_slip_url', 500)->nullable();
            $table->text('pix_payload')->nullable();
            $table->longText('pix_qr_base64')->nullable();
            $table->string('payer_name', 120)->nullable();
            $table->string('payer_document_hash', 64)->nullable()->index();
            $table->string('environment', 12);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->index(['created_at']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20)->default('asaas');
            $table->string('external_id', 80)->unique(); // id do evento do Asaas
            $table->string('event', 60)->index();
            $table->string('resource_id', 40)->nullable()->index(); // payment.id / subscription.id
            $table->json('payload');
            $table->string('status', 20)->default('received'); // received | processed | ignored | failed
            $table->text('error')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('role')->constrained('plans')->nullOnDelete();
            $table->timestamp('plan_expires_at')->nullable()->after('plan_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn('plan_expires_at');
        });
        foreach (['webhook_events', 'payments', 'subscriptions', 'asaas_customers', 'plans'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
