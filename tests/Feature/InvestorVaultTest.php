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

    public function test_can_export_filtered_investor_logs_to_xlsx_and_pdf_data(): void
    {
        $investorA = Investor::create([
            'name' => 'مستثمر أ',
            'code' => 'INV-010',
            'currency' => 'IQD',
            'status' => 'active',
        ]);

        $investorB = Investor::create([
            'name' => 'مستثمر ب',
            'code' => 'INV-011',
            'currency' => 'IQD',
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)->post("/investors/{$investorA->id}/deposit", [
            'amount' => 100000,
            'transaction_date' => '2026-11-01',
            'notes' => 'حركة قديمة خارج الفترة',
        ]);

        $this->actingAs($this->admin)->post("/investors/{$investorA->id}/deposit", [
            'amount' => 250000,
            'transaction_date' => '2026-11-15',
            'notes' => 'حركة داخل الفترة',
        ]);

        $this->actingAs($this->admin)->post("/investors/{$investorB->id}/deposit-profit", [
            'amount' => 75000,
            'transaction_date' => '2026-11-18',
            'notes' => 'ربح داخل الفترة',
        ]);

        // 1. Verify single investor PDF/print payload respects date filter
        $this->actingAs($this->admin)
            ->get("/investors/{$investorA->id}?from_date=2026-11-10&to_date=2026-11-20")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Investors/Show')
                ->has('allTransactions', 1)
                ->where('allTransactions.0.notes', 'حركة داخل الفترة')
                ->where('periodStats.totalDeposits', 250000)
            );

        // 2. Verify single investor Excel (.xlsx) download respects date filter
        $singleExcelResponse = $this->actingAs($this->admin)
            ->get("/investors/{$investorA->id}/export-excel?from_date=2026-11-10&to_date=2026-11-20");

        $singleExcelResponse->assertStatus(200);
        $file = $singleExcelResponse->getFile();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($file->getPathname()) === true);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertIsString($sheetXml);
        $this->assertStringContainsString('حركة داخل الفترة', $sheetXml);
        $this->assertStringNotContainsString('حركة قديمة خارج الفترة', $sheetXml);

        // 3. Verify all-investors Excel (.xlsx) download respects date filter
        $allExcelResponse = $this->actingAs($this->admin)
            ->get('/investors/export-excel?from_date=2026-11-10&to_date=2026-11-20');

        $allExcelResponse->assertStatus(200);
        $allFile = $allExcelResponse->getFile();
        $allZip = new \ZipArchive();
        $this->assertTrue($allZip->open($allFile->getPathname()) === true);
        $allSheetXml = $allZip->getFromName('xl/worksheets/sheet1.xml');
        $allZip->close();

        $this->assertIsString($allSheetXml);
        $this->assertStringContainsString('حركة داخل الفترة', $allSheetXml);
        $this->assertStringContainsString('ربح داخل الفترة', $allSheetXml);
        $this->assertStringNotContainsString('حركة قديمة خارج الفترة', $allSheetXml);
    }

    public function test_investor_supports_both_iqd_and_usd_deposits_withdrawals_profits_and_filters(): void
    {
        $investor = Investor::create([
            'name' => 'مساهم عملتين',
            'code' => 'INV-DUAL-01',
            'currency' => 'IQD',
            'status' => 'active',
        ]);

        // Deposit IQD & USD
        $this->actingAs($this->admin)->post("/investors/{$investor->id}/deposit", [
            'currency' => 'IQD',
            'amount' => 1000000,
            'transaction_date' => '2026-11-10',
            'notes' => 'إيداع دينار',
        ])->assertRedirect();

        $this->actingAs($this->admin)->post("/investors/{$investor->id}/deposit", [
            'currency' => 'USD',
            'amount' => 5000,
            'transaction_date' => '2026-11-11',
            'notes' => 'إيداع دولار',
        ])->assertRedirect();

        // Deposit Profit IQD & USD
        $this->actingAs($this->admin)->post("/investors/{$investor->id}/deposit-profit", [
            'currency' => 'IQD',
            'amount' => 250000,
            'transaction_date' => '2026-11-12',
            'notes' => 'ربح دينار',
        ])->assertRedirect();

        $this->actingAs($this->admin)->post("/investors/{$investor->id}/deposit-profit", [
            'currency' => 'USD',
            'amount' => 400,
            'transaction_date' => '2026-11-13',
            'notes' => 'ربح دولار',
        ])->assertRedirect();

        // Withdraw IQD from capital and USD from profit
        $this->actingAs($this->admin)->post("/investors/{$investor->id}/withdraw", [
            'currency' => 'IQD',
            'amount' => 300000,
            'withdraw_from' => 'capital',
            'transaction_date' => '2026-11-14',
            'notes' => 'سحب دينار',
        ])->assertRedirect();

        $this->actingAs($this->admin)->post("/investors/{$investor->id}/withdraw", [
            'currency' => 'USD',
            'amount' => 150,
            'withdraw_from' => 'profit',
            'transaction_date' => '2026-11-15',
            'notes' => 'سحب دولار',
        ])->assertRedirect();

        $investor->refresh();
        $this->assertEquals(700000.00, (float) $investor->capital_balance);
        $this->assertEquals(250000.00, (float) $investor->profit_balance);
        $this->assertEquals(300000.00, (float) $investor->total_withdrawn_capital);

        $this->assertEquals(5000.00, (float) $investor->capital_balance_usd);
        $this->assertEquals(250.00, (float) $investor->profit_balance_usd);
        $this->assertEquals(150.00, (float) $investor->total_withdrawn_profits_usd);

        // Cannot delete investor while USD balance > 0 even if IQD were 0
        $this->actingAs($this->admin)->delete("/investors/{$investor->id}")
            ->assertSessionHas('error');

        // Filter show page by currency=USD
        $this->actingAs($this->admin)
            ->get("/investors/{$investor->id}?currency=USD")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Investors/Show')
                ->has('transactions.data', 3)
                ->where('vaultStats.totalDepositsUsd', 5000)
                ->where('vaultStats.totalProfitDepositsUsd', 400)
                ->where('vaultStats.totalWithdrawalsUsd', 150)
            );

        // Excel export respects currency=USD filter
        $usdExcel = $this->actingAs($this->admin)
            ->get("/investors/{$investor->id}/export-excel?currency=USD");
        $usdExcel->assertStatus(200);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($usdExcel->getFile()->getPathname()) === true);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertIsString($xml);
        $this->assertStringContainsString('إيداع دولار', $xml);
        $this->assertStringNotContainsString('إيداع دينار', $xml);
    }
}
