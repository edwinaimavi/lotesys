<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\InvoiceController;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceApiLog;
use App\Services\ApisPeruService;
use App\Services\InvoiceArtifactService;
use App\Services\InvoiceSunatRecoveryService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class InvoicePdfArtifactRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'sqlite') {
            $this->fail('Esta prueba solo puede ejecutarse en testing con SQLite.');
        }

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('ruc');
            $table->timestamps();
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('document_type');
            $table->string('series');
            $table->string('number');
            $table->string('sunat_status');
            $table->string('pdf_path')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('invoice_api_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->string('action')->nullable();
            $table->longText('request_payload')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('invoice_api_logs');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('companies');
        parent::tearDown();
    }

    public function test_accepted_invoice_with_zero_byte_pdf_recovers_only_pdf_endpoint(): void
    {
        [$invoice, $payload] = $this->fixture('accepted', true);
        Storage::disk('public')->put($invoice->pdf_path, '');

        $api = $this->createMock(ApisPeruService::class);
        $api->expects($this->once())->method('useCompanyRuc')->with('20600000001')->willReturnSelf();
        $api->expects($this->once())->method('getInvoicePdf')->with($payload)->willReturn([
            'success' => true,
            'data' => $this->validPdf(),
        ]);
        $api->expects($this->never())->method('sendInvoice');
        $api->expects($this->never())->method('getInvoiceStatus');

        $result = (new InvoiceSunatRecoveryService($api))->recoverPdfArtifact($invoice, 99);

        $invoice->refresh();
        $this->assertTrue($result['success']);
        $this->assertSame('accepted', $invoice->sunat_status);
        $this->assertSame('B002', $invoice->series);
        $this->assertSame('123', $invoice->number);
        $this->assertSame(99, $invoice->updated_by);
        $this->assertSame($invoice->pdf_path, (new InvoiceArtifactService())->resolveValidPdfPath($invoice->pdf_path));

        $recovery = $this->createMock(InvoiceSunatRecoveryService::class);
        $recovery->expects($this->never())->method('recoverPdfArtifact');
        $response = (new InvoiceController())->downloadPdf(
            $invoice->id,
            new InvoiceArtifactService(),
            $recovery
        );

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_accepted_invoice_without_historical_payload_is_not_reissued(): void
    {
        [$invoice] = $this->fixture('accepted', false);
        $api = $this->createMock(ApisPeruService::class);
        $api->expects($this->never())->method('useCompanyRuc');
        $api->expects($this->never())->method('getInvoicePdf');
        $api->expects($this->never())->method('sendInvoice');

        $result = (new InvoiceSunatRecoveryService($api))->recoverPdfArtifact($invoice);

        $this->assertFalse($result['success']);
        $this->assertSame('missing_payload', $result['status']);
    }

    public function test_pending_or_rejected_invoice_never_attempts_pdf_recovery(): void
    {
        foreach (['pending', 'rejected'] as $status) {
            [$invoice] = $this->fixture($status, true, $status);
            $api = $this->createMock(ApisPeruService::class);
            $api->expects($this->never())->method('useCompanyRuc');
            $api->expects($this->never())->method('getInvoicePdf');
            $api->expects($this->never())->method('sendInvoice');

            $result = (new InvoiceSunatRecoveryService($api))->recoverPdfArtifact($invoice);

            $this->assertFalse($result['success']);
            $this->assertSame('not_applicable', $result['status']);
        }
    }

    public function test_download_action_does_not_serve_zero_byte_file_when_recovery_fails(): void
    {
        [$invoice] = $this->fixture('accepted', false);
        Storage::disk('public')->put($invoice->pdf_path, '');

        $recovery = $this->createMock(InvoiceSunatRecoveryService::class);
        $recovery->expects($this->once())->method('recoverPdfArtifact')->willReturn([
            'success' => false,
            'message' => 'No hay payload histórico.',
        ]);

        $response = (new InvoiceController())->downloadPdf(
            $invoice->id,
            new InvoiceArtifactService(),
            $recovery
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNotSame(200, $response->getStatusCode());
    }

    private function fixture(string $status, bool $withLog, string $suffix = ''): array
    {
        $company = Company::create(['ruc' => '20600000001']);
        $number = '123' . $suffix;
        $invoice = Invoice::create([
            'company_id' => $company->id,
            'document_type' => 'receipt',
            'series' => 'B002',
            'number' => $number,
            'sunat_status' => $status,
            'pdf_path' => 'invoices/old-' . $number . '.pdf',
        ]);
        $payload = [
            'tipoDoc' => '03',
            'serie' => 'B002',
            'correlativo' => $number,
            'company' => ['ruc' => '20600000001'],
        ];

        if ($withLog) {
            InvoiceApiLog::create([
                'invoice_id' => $invoice->id,
                'action' => 'send',
                'request_payload' => json_encode($payload),
            ]);
        }

        return [$invoice, $payload];
    }

    private function validPdf(): string
    {
        return "%PDF-1.7\n" . str_repeat('RECOVERED-PDF-', 20) . "\n%%EOF";
    }
}
