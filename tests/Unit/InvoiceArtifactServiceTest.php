<?php

namespace Tests\Unit;

use App\Services\InvoiceArtifactService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvoiceArtifactServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_valid_pdf_is_written_and_verified_on_disk(): void
    {
        $service = new InvoiceArtifactService();
        $content = "%PDF-1.7\n" . str_repeat('A', 200) . "\n%%EOF";

        $path = $service->storeValidInvoicePdf('invoices/test.pdf', $content);

        Storage::disk('public')->assertExists($path);
        $this->assertGreaterThan(InvoiceArtifactService::MINIMUM_PDF_BYTES, Storage::disk('public')->size($path));
        $this->assertSame($path, $service->resolveValidPdfPath($path));
    }

    public function test_zero_byte_existing_file_is_never_resolved_as_pdf(): void
    {
        Storage::disk('public')->put('invoices/empty.pdf', '');

        $this->assertNull(
            (new InvoiceArtifactService())->resolveValidPdfPath('invoices/empty.pdf')
        );
    }
}
