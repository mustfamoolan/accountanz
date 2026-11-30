<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TreasuryExportAndFilterTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'المدير العام',
            'username' => 'admin_treasury_test',
            'role' => 'admin',
        ]);
    }

    public function test_treasury_filters_and_excel_pdf_export_respect_all_active_filters(): void
    {
        // 1. IQD deposit outside date range
        $this->actingAs($this->admin)->post('/treasury/deposit', [
            'currency' => 'IQD',
            'amount' => 500000,
            'transaction_date' => '2026-11-01',
            'description' => 'إيداع قديم خارج الفترة',
        ])->assertRedirect();

        // 2. IQD deposit inside date range
        $this->actingAs($this->admin)->post('/treasury/deposit', [
            'currency' => 'IQD',
            'amount' => 1200000,
            'transaction_date' => '2026-11-15',
            'description' => 'إيداع مبيعات داخل الفترة',
        ])->assertRedirect();

        // 3. IQD withdrawal inside date range
        $this->actingAs($this->admin)->post('/treasury/withdraw', [
            'currency' => 'IQD',
            'amount' => 300000,
            'transaction_date' => '2026-11-18',
            'description' => 'سحب مصاريف تشغيلية',
        ])->assertRedirect();

        // 4. USD deposit inside date range
        $this->actingAs($this->admin)->post('/treasury/deposit', [
            'currency' => 'USD',
            'amount' => 2500,
            'transaction_date' => '2026-11-19',
            'description' => 'إيداع دولار داخل الفترة',
        ])->assertRedirect();

        // Verify filtered PDF/Print payload (date + currency)
        $this->actingAs($this->admin)
            ->get('/treasury?from_date=2026-11-10&to_date=2026-11-20&currency=IQD')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Treasury/Index')
                ->has('allTransactions', 2)
                ->where('stats.totalDepositsIqd', 1200000)
                ->where('stats.totalWithdrawalsIqd', 300000)
                ->where('stats.totalDepositsUsd', 0)
            );

        // Verify type & search filters
        $this->actingAs($this->admin)
            ->get('/treasury?type=withdrawal&search=مصاريف')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Treasury/Index')
                ->has('allTransactions', 1)
                ->where('allTransactions.0.description', 'سحب مصاريف تشغيلية')
            );

        // Verify Excel (.xlsx) export respects date, currency, type, and search filters
        $excelResponse = $this->actingAs($this->admin)
            ->get('/treasury/export-excel?from_date=2026-11-10&to_date=2026-11-20&currency=IQD&type=deposit');

        $excelResponse->assertStatus(200);
        $file = $excelResponse->getFile();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($file->getPathname()) === true);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertIsString($sheetXml);
        $this->assertStringContainsString('إيداع مبيعات داخل الفترة', $sheetXml);
        $this->assertStringNotContainsString('إيداع قديم خارج الفترة', $sheetXml);
        $this->assertStringNotContainsString('سحب مصاريف تشغيلية', $sheetXml);
        $this->assertStringNotContainsString('إيداع دولار داخل الفترة', $sheetXml);
    }
}
