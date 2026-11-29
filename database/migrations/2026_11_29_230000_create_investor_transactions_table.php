<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('investor_transactions')) {
            Schema::create('investor_transactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('investor_id')->constrained('investors')->cascadeOnDelete();
                $table->string('reference_no')->unique();
                $table->string('type', 50); // deposit, capital_withdrawal, profit_deposit, profit_withdrawal
                $table->decimal('amount', 18, 2);
                $table->string('currency', 10)->default('IQD');
                $table->decimal('balance_before', 18, 2)->default(0.00);
                $table->decimal('balance_after', 18, 2)->default(0.00);
                $table->decimal('total_balance_before', 18, 2)->default(0.00);
                $table->decimal('total_balance_after', 18, 2)->default(0.00);
                $table->text('notes')->nullable();
                $table->timestamp('transaction_date')->useCurrent();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['investor_id', 'transaction_date']);
                $table->index('type');
            });
        }

        // Preserve any existing investor-linked transactions from treasury_transactions safely
        if (Schema::hasTable('treasury_transactions') && Schema::hasTable('investors')) {
            $investorIds = DB::table('investors')->pluck('id')->all();
            $legacyRows = DB::table('treasury_transactions')
                ->whereNotNull('investor_id')
                ->whereIn('investor_id', $investorIds)
                ->orderBy('id')
                ->get();

            $typeMap = [
                'capital_deposit' => 'deposit',
                'capital_withdrawal' => 'capital_withdrawal',
                'profit_distribution' => 'profit_deposit',
                'profit_withdrawal' => 'profit_withdrawal',
            ];

            foreach ($legacyRows as $row) {
                DB::table('investor_transactions')->insertOrIgnore([
                    'investor_id' => $row->investor_id,
                    'reference_no' => 'MIG-' . $row->reference_no,
                    'type' => $typeMap[$row->type] ?? $row->type,
                    'amount' => $row->amount,
                    'currency' => $row->currency ?? 'IQD',
                    'balance_before' => $row->type === 'profit_distribution' ? $row->balance_before : 0.00,
                    'balance_after' => $row->type === 'profit_distribution' ? $row->balance_after : 0.00,
                    'total_balance_before' => 0.00,
                    'total_balance_after' => 0.00,
                    'notes' => $row->description,
                    'transaction_date' => $row->transaction_date,
                    'created_by' => $row->created_by,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_transactions');
    }
};
