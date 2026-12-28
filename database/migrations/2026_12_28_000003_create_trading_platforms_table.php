<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RECORD_TABLES = [
        'trading_accounts', 'trading_positions', 'trading_orders',
        'trading_transactions', 'trading_tickets', 'trading_ticket_messages',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Ids are now local ones, so rows synced before this cannot be kept as is.
        if (DB::table('trading_clients')->exists()) {
            throw new RuntimeException('trading_clients must be empty before adding platforms. Back up and clear the trading tables, then sync again.');
        }

        Schema::create('trading_platforms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('url')->unique();
            $table->text('secret'); // encrypted
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('trading_clients', function (Blueprint $table) {
            $table->foreignId('platform_id')->constrained('trading_platforms')->restrictOnDelete();
            $table->uuid('remote_id');
            $table->unique(['platform_id', 'remote_id']);
        });

        foreach (self::RECORD_TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->uuid('remote_id')->nullable());
        }

        $this->addPlatformFromEnvironment();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::RECORD_TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('remote_id'));
        }

        Schema::table('trading_clients', function (Blueprint $table) {
            $table->dropForeign(['platform_id']);
            $table->dropUnique(['platform_id', 'remote_id']);
            $table->dropColumn(['platform_id', 'remote_id']);
        });

        Schema::dropIfExists('trading_platforms');
    }

    /**
     * Carry over the single platform that used to be set in .env.
     */
    private function addPlatformFromEnvironment(): void
    {
        $url = rtrim((string) config('services.trading.url'), '/');
        $secret = (string) config('services.trading.secret');

        if ($secret === '' || ! str_starts_with($url, 'https://')) {
            return;
        }

        DB::table('trading_platforms')->insert([
            'name' => (string) parse_url($url, PHP_URL_HOST),
            'url' => $url,
            'secret' => Crypt::encryptString($secret),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
