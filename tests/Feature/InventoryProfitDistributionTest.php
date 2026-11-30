<?php

namespace Tests\Feature;

use App\Models\Investor;
use App\Models\InvestorTransaction;
use App\Models\PeriodicInventory;
use App\Models\User;
use App\Services\InvestorVaultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryProfitDistributionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'المحاسب',
            'username' => 'accountant_inv_dist',
            'role' => 'admin',
        ]);
    }

    public function test_creating_inventory_with_positive_profit_distributes_equally_with_private_notes(): void
    {
        $s1 = Investor::create(['name' => 'مساهم 1', 'code' => 'INV-001', 'currency' => 'IQD', 'status' => 'active']);
        $s2 = Investor::create(['name' => 'مساهم 2', 'code' => 'INV-002', 'currency' => 'IQD', 'status' => 'active']);
        $s3 = Investor::create(['name' => 'مساهم 3', 'code' => 'INV-003', 'currency' => 'IQD', 'status' => 'active']);
        $inactive = Investor::create(['name' => 'مساهم متوقف', 'code' => 'INV-004', 'currency' => 'IQD', 'status' => 'inactive']);

        // Current Net Worth = 115,000,000; Previous Net Worth = 100,000,000 => Profit = 15,000,000
        // 15,000,000 / 3 active shareholders = 5,000,000 each
        $response = $this->actingAs($this->admin)->post('/inventories', [
            'title' => 'جرد شهر تشرين الثاني',
            'inventory_date' => '2026-11-30',
            'actual_cash' => 115000000,
            'bank_balance' => 0,
            'previous_net_worth' => 100000000,
            'receivables' => [],
            'payables' => [],
            'customs' => [],
            'expenses' => [],
        ]);

        $inventory = PeriodicInventory::latest('id')->firstOrFail();
        $response->assertRedirect("/inventories/{$inventory->id}");

        $this->assertEquals(115000000.00, (float) $inventory->net_worth);
        $this->assertEquals(15000000.00, (float) $inventory->inventory_profit);
        $this->assertTrue($inventory->profit_distributed);
        $this->assertEquals(3, $inventory->distributed_investors_count);
        $this->assertEquals(5000000.00, (float) $inventory->distributed_share_amount);

        foreach ([$s1, $s2, $s3] as $shareholder) {
            $shareholder->refresh();
            $this->assertEquals(5000000.00, (float) $shareholder->profit_balance);
            $this->assertEquals(0.00, (float) $shareholder->profit_balance_usd);

            $tx = InvestorTransaction::where('investor_id', $shareholder->id)->firstOrFail();
            $this->assertEquals('profit_deposit', $tx->type);
            $this->assertEquals('IQD', $tx->currency);
            $this->assertEquals(5000000.00, (float) $tx->amount);
            $this->assertEquals($inventory->id, $tx->periodic_inventory_id);

            // Privacy check: note only mentions shareholder's own inventory title & date, NOT total profit or investor count
            $this->assertStringContainsString('ربح جرد شهر تشرين الثاني', (string) $tx->notes);
            $this->assertStringContainsString('2026-11-30', (string) $tx->notes);
            $this->assertStringNotContainsString('15,000,000', (string) $tx->notes);
            $this->assertStringNotContainsString('15000000', (string) $tx->notes);
            $this->assertStringNotContainsString('حصة', (string) $tx->notes);
        }

        $inactive->refresh();
        $this->assertEquals(0.00, (float) $inactive->profit_balance);
        $this->assertEquals(0, InvestorTransaction::where('investor_id', $inactive->id)->count());

        // Calling distributeInventoryProfit or recalculateAll again does NOT duplicate distribution
        $secondAttempt = app(InvestorVaultService::class)->distributeInventoryProfit($inventory, $this->admin->id);
        $this->assertFalse($secondAttempt['distributed']);

        $this->actingAs($this->admin)->post('/inventories/recalculate')->assertRedirect('/inventories');
        $s1->refresh();
        $this->assertEquals(5000000.00, (float) $s1->profit_balance);
    }

    public function test_non_divisible_profit_sums_exactly_and_loss_is_not_distributed(): void
    {
        $s1 = Investor::create(['name' => 'أ', 'code' => 'INV-A', 'currency' => 'IQD', 'status' => 'active']);
        $s2 = Investor::create(['name' => 'ب', 'code' => 'INV-B', 'currency' => 'IQD', 'status' => 'active']);
        $s3 = Investor::create(['name' => 'ج', 'code' => 'INV-C', 'currency' => 'IQD', 'status' => 'active']);

        // 20,000,000 profit / 3 shareholders
        $this->actingAs($this->admin)->post('/inventories', [
            'title' => 'جرد 20 مليون',
            'inventory_date' => '2026-11-30',
            'actual_cash' => 120000000,
            'bank_balance' => 0,
            'previous_net_worth' => 100000000,
        ]);

        $s1->refresh();
        $s2->refresh();
        $s3->refresh();

        $sum = round((float) $s1->profit_balance + (float) $s2->profit_balance + (float) $s3->profit_balance, 2);
        $this->assertEquals(20000000.00, $sum);

        // Next inventory with loss: 110M - 120M = -10M => no distribution
        $this->actingAs($this->admin)->post('/inventories', [
            'title' => 'جرد بخسارة',
            'inventory_date' => '2026-12-01',
            'actual_cash' => 110000000,
            'bank_balance' => 0,
            'previous_net_worth' => 120000000,
        ]);

        $lossInv = PeriodicInventory::where('title', 'جرد بخسارة')->firstOrFail();
        $this->assertEquals(-10000000.00, (float) $lossInv->inventory_profit);
        $this->assertFalse($lossInv->profit_distributed);

        $s1->refresh();
        $s2->refresh();
        $s3->refresh();
        $this->assertEquals(20000000.00, round((float) $s1->profit_balance + (float) $s2->profit_balance + (float) $s3->profit_balance, 2));
    }
}
