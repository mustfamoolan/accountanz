<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investors', function (Blueprint $table) {
            $table->decimal('capital_balance_usd', 18, 2)->default(0.00)->after('capital_balance');
            $table->decimal('profit_balance_usd', 18, 2)->default(0.00)->after('profit_balance');
            $table->decimal('total_withdrawn_capital_usd', 18, 2)->default(0.00)->after('total_withdrawn_capital');
            $table->decimal('total_withdrawn_profits_usd', 18, 2)->default(0.00)->after('total_withdrawn_profits');
        });

        // نقل أرصدة المستثمرين المسجلين سابقاً بعملة USD إلى حقول الدولار الجديدة
        DB::table('investors')
            ->where('currency', 'USD')
            ->orderBy('id')
            ->chunk(100, function ($investors) {
                foreach ($investors as $investor) {
                    DB::table('investors')
                        ->where('id', $investor->id)
                        ->update([
                            'capital_balance_usd' => $investor->capital_balance,
                            'profit_balance_usd' => $investor->profit_balance,
                            'total_withdrawn_capital_usd' => $investor->total_withdrawn_capital,
                            'total_withdrawn_profits_usd' => $investor->total_withdrawn_profits,
                            'capital_balance' => 0.00,
                            'profit_balance' => 0.00,
                            'total_withdrawn_capital' => 0.00,
                            'total_withdrawn_profits' => 0.00,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('investors', function (Blueprint $table) {
            $table->dropColumn([
                'capital_balance_usd',
                'profit_balance_usd',
                'total_withdrawn_capital_usd',
                'total_withdrawn_profits_usd',
            ]);
        });
    }
};
