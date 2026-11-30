<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('periodic_inventories', function (Blueprint $table) {
            $table->boolean('profit_distributed')->default(false)->after('inventory_profit');
            $table->timestamp('distributed_at')->nullable()->after('profit_distributed');
            $table->unsignedInteger('distributed_investors_count')->default(0)->after('distributed_at');
            $table->decimal('distributed_share_amount', 18, 2)->default(0.00)->after('distributed_investors_count');
        });

        Schema::table('investor_transactions', function (Blueprint $table) {
            $table->foreignId('periodic_inventory_id')
                ->nullable()
                ->after('investor_id')
                ->constrained('periodic_inventories')
                ->nullOnDelete();

            $table->index('periodic_inventory_id');
        });
    }

    public function down(): void
    {
        Schema::table('investor_transactions', function (Blueprint $table) {
            $table->dropForeign(['periodic_inventory_id']);
            $table->dropIndex(['periodic_inventory_id']);
            $table->dropColumn('periodic_inventory_id');
        });

        Schema::table('periodic_inventories', function (Blueprint $table) {
            $table->dropColumn([
                'profit_distributed',
                'distributed_at',
                'distributed_investors_count',
                'distributed_share_amount',
            ]);
        });
    }
};
