<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('trading_clients', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->string('client_id')->nullable()->index();
            $table->string('full_name')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->boolean('is_client')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('account_status')->nullable(); // client|demo|active|pending_activation|no_account
            $table->string('kyc_status')->nullable(); // not_submitted|pending|approved|rejected
            $table->decimal('balance', 18, 2)->default(0);
            $table->decimal('equity', 18, 2)->default(0);
            $table->decimal('withdrawable', 18, 2)->default(0);
            $table->decimal('bonus_total', 18, 2)->default(0);
            $table->timestamp('remote_created_at')->nullable();
            $table->timestamp('remote_updated_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trading_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->index();
            $table->string('account_number')->index();
            $table->string('account_type')->nullable();
            $table->decimal('balance', 18, 2)->default(0);
            $table->decimal('equity', 18, 2)->default(0);
            $table->decimal('margin', 18, 2)->default(0);
            $table->decimal('free_margin', 18, 2)->default(0);
            $table->decimal('bonus_credit', 18, 2)->default(0);
            $table->integer('leverage')->nullable();
            $table->string('currency', 10)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('remote_created_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trading_positions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->index();
            $table->uuid('account_id')->index();
            $table->string('ticket')->nullable();
            $table->string('symbol')->index();
            $table->string('side', 10);
            $table->decimal('volume', 18, 4);
            $table->decimal('open_price', 18, 6)->nullable();
            $table->decimal('current_price', 18, 6)->nullable();
            $table->decimal('stop_loss', 18, 6)->nullable();
            $table->decimal('take_profit', 18, 6)->nullable();
            $table->decimal('profit', 18, 2)->default(0);
            $table->decimal('commission', 18, 2)->default(0);
            $table->decimal('swap', 18, 2)->default(0);
            $table->decimal('settled_profit', 18, 2)->nullable();
            $table->boolean('is_closed')->default(false)->index();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trading_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->index();
            $table->uuid('account_id')->index();
            $table->string('symbol')->index();
            $table->string('order_type', 20);
            $table->string('side', 10);
            $table->decimal('volume', 18, 4);
            $table->decimal('price', 18, 6)->nullable();
            $table->decimal('stop_loss', 18, 6)->nullable();
            $table->decimal('take_profit', 18, 6)->nullable();
            $table->decimal('filled_price', 18, 6)->nullable();
            $table->decimal('filled_volume', 18, 4)->nullable();
            $table->string('status', 20)->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('remote_created_at')->nullable();
            $table->timestamp('remote_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trading_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->index();
            $table->uuid('account_id')->nullable()->index();
            $table->string('type', 30)->index();
            $table->decimal('amount', 18, 2);
            $table->string('currency', 10)->nullable();
            $table->string('status', 20)->index();
            $table->string('payment_method')->nullable();
            $table->string('reference')->nullable();
            $table->timestamp('remote_created_at')->nullable()->index();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trading_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->index();
            $table->string('ticket_number')->nullable();
            $table->string('subject')->nullable();
            $table->text('description')->nullable();
            $table->string('category')->nullable();
            $table->string('priority')->nullable();
            $table->string('status')->index();
            $table->boolean('unread_for_trader')->default(false);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('remote_created_at')->nullable();
            $table->timestamp('remote_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trading_ticket_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id')->index();
            $table->string('sender_type', 10);            // user|staff
            $table->string('sender_name')->nullable();
            $table->text('message')->nullable();
            $table->string('attachment_name')->nullable();
            $table->text('attachment_url')->nullable();
            $table->timestamp('remote_created_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trading_ticket_messages');
        Schema::dropIfExists('trading_tickets');
        Schema::dropIfExists('trading_transactions');
        Schema::dropIfExists('trading_orders');
        Schema::dropIfExists('trading_positions');
        Schema::dropIfExists('trading_accounts');
        Schema::dropIfExists('trading_clients');
    }
};
