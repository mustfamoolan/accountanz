<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Fund;
use App\Models\Investor;
use App\Models\InvestorTransaction;
use App\Models\TreasuryTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InvestorVaultTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'المدير العام',
            'username' => 'admin_test',
            'role' => 'admin',
        ]);
    }

    public function test_can_create_investor_with_optional_phone_and_notes(): void
    {
        $response = $this->actingAs($this->admin)->post('/investors', [
            'name' => 'حسين علي',
            'phone' => null,
            'notes' => null,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('investors', [
            'name' => 'حسين علي',
            'phone' => null,
            'notes' => null,
            'currency' => 'IQD',
            'capital_balance' => 0,
            'profit_balance' => 0,
        ]);
    }

    public function test_investor_private_vault_operations_do_not_touch_main_treasury(): void
    {
        // Setup main vault & bank with known balances
        $vaultIqd = Fund::create([
            'name' => 'الخزنة (دينار)',
            'code' => 'VAULT-IQD',
            'type' => 'main',
            'currency' => 'IQD',
            'balance' => 10000000.00,
            'status' => 'active',
        ]);

        $bank = Bank::create([
            'name' => 'مصرف الرافدين',
            'account_number' => '123456',
            'currency' => 'IQD',
            'balance' => 5000000.00,
            'status' => 'active',
        ]);

        $treasuryCountBefore = TreasuryTransaction::count();

        $investor = Investor::create([
            'name' => 'مستثمر مستقل',
            'code' => 'INV-001',
            'currency' => 'IQD',
            'capital_balance' => 0,
            'profit_balance' => 0,
            'status' => 'active',
        ]);

        // 1. Deposit (with optional note omitted)
        $this->actingAs($this->admin)->post("/investors/{$investor->id}/deposit", [
            'amount' => 3000000,
            'transaction_date' => '2026-11-20',
            'notes' => '',
        ])->assertRedirect();

        // 2. Profit deposit (with note)
        $this->actingAs($this->admin)->post("/investors/{$investor->id}/deposit-profit", [
            'amount' => 500000,
            'transaction_date' => '2026-11-25',
            'notes' => 'ربح شهر تشرين الثاني',
        ])->assertRedirect();

        // 3. Withdraw from profit
        $this->actingAs($this->admin)->post("/investors/{$investor->id}/withdraw", [
            'amount' => 200000,
            'withdraw_from' => 'profit',
            'transaction_date' => '2026-11-28',
            'notes' => 'سحب جزء من الأرباح',
        ])->assertRedirect();

        // 4. Withdraw from capital
        $this->actingAs($this->admin)->post("/investors/{$investor->id}/withdraw", [
            'amount' => 1000000,
            'withdraw_from' => 'capital',
            'transaction_date' => '2026-11-29',
            'notes' => null,
        ])->assertRedirect();

        $investor->refresh();
        $vaultIqd->refresh();
        $bank->refresh();

        // Investor balances updated accurately
        $this->assertEquals(2000000.00, (float) $investor->capital_balance);
        $this->assertEquals(300000.00, (float) $investor->profit_balance);
        $this->assertEquals(1000000.00, (float) $investor->total_withdrawn_capital);
        $this->assertEquals(200000.00, (float) $investor->total_withdrawn_profits);

        // Tracking log recorded all 4 transactions
        $this->assertEquals(4, InvestorTransaction::where('investor_id', $investor->id)->count());

        // Main vault, bank, and treasury_transactions completely untouched
        $this->assertEquals(10000000.00, (float) $vaultIqd->balance);
        $this->assertEquals(5000000.00, (float) $bank->balance);
        $this->assertEquals($treasuryCountBefore, TreasuryTransaction::count());

        // Dashboard remains connected to investor totals
        $this->actingAs($this->admin)->get('/dashboard')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('metrics.totalInvestorsCapital', 2000000)
                ->where('metrics.totalInvestorsProfit', 300000)
            );
    }

    public function test_cannot_overdraw_investor_capital_or_profit(): void
    {
        $investor = Investor::create([
            'name' => 'أحمد',
            'code' => 'INV-002',
            'currency' => 'IQD',
            'capital_balance' => 100000,
            'profit_balance' => 50000,
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)->post("/investors/{$investor->id}/withdraw", [
            'amount' => 150000,
            'withdraw_from' => 'capital',
            'transaction_date' => '2026-11-29',
        ])->assertSessionHas('error');

        $this->actingAs($this->admin)->post("/investors/{$investor->id}/withdraw", [
            'amount' => 60000,
            'withdraw_from' => 'profit',
            'transaction_date' => '2026-11-29',
        ])->assertSessionHas('error');

        $investor->refresh();
        $this->assertEquals(100000.00, (float) $investor->capital_balance);
        $this->assertEquals(50000.00, (float) $investor->profit_balance);
    }

    public function test_investor_show_and_filters_render_correctly(): void
    {
        $investor = Investor::create([
            'name' => 'سعد',
            'code' => 'INV-003',
            'currency' => 'IQD',
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)->post("/investors/{$investor->id}/deposit", [
            'amount' => 500000,
            'transaction_date' => '2026-11-10',
            'notes' => 'دفعة أولى',
        ]);

        $this->actingAs($this->admin)->post("/investors/{$investor->id}/deposit-profit", [
            'amount' => 100000,
            'transaction_date' => '2026-11-20',
            'notes' => 'ربح',
        ]);

        $this->actingAs($this->admin)
            ->get("/investors/{$investor->id}?type=profit_deposit&from_date=2026-11-15&to_date=2026-11-25")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Investors/Show')
                ->has('transactions.data', 1)
                ->where('transactions.data.0.type', 'profit_deposit')
            );
    }

    public function test_can_delete_investor_only_when_balance_is_zero(): void
    {
        $investor = Investor::create([
            'name' => 'مؤقت',
            'code' => 'INV-004',
            'currency' => 'IQD',
            'capital_balance' => 1000,
            'profit_balance' => 0,
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)->delete("/investors/{$investor->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('investors', ['id' => $investor->id]);

        $investor->update(['capital_balance' => 0]);

        $this->actingAs($this->admin)->delete("/investors/{$investor->id}")
            ->assertRedirect('/investors');
        $this->assertDatabaseMissing('investors', ['id' => $investor->id]);
    }
}
