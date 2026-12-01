<?php

namespace Tests\Unit;

use App\Services\ApisPeruService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use ReflectionProperty;
use Tests\TestCase;

class ApisPeruPdfTest extends TestCase
{
    public function test_valid_binary_pdf_is_accepted(): void
    {
        Http::fake([
            '*/invoice/pdf' => Http::response($this->validPdf(), 200, [
                'Content-Type' => 'application/pdf',
            ]),
        ]);

        $result = $this->serviceWithToken()->getInvoicePdf(['serie' => 'B002']);

        $this->assertTrue($result['success']);
        $this->assertSame('application/pdf', $result['content_type']);
        $this->assertSame(strlen($this->validPdf()), $result['size']);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://facturacion.apisperu.com/api/v1/invoice/pdf'
                && $request->hasHeader('Accept', 'application/pdf');
        });
    }

    public function test_empty_http_200_body_is_rejected(): void
    {
        Http::fake(['*/invoice/pdf' => Http::response('', 200, [
            'Content-Type' => 'application/pdf',
        ])]);

        $result = $this->serviceWithToken()->getInvoicePdf([]);

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['size']);
        $this->assertArrayNotHasKey('data', $result);
    }

    public function test_json_http_200_body_is_rejected(): void
    {
        Http::fake(['*/invoice/pdf' => Http::response(
            '{"message":"error"}',
            200,
            ['Content-Type' => 'application/json']
        )]);

        $result = $this->serviceWithToken()->getInvoicePdf([]);

        $this->assertFalse($result['success']);
        $this->assertSame('application/json', $result['content_type']);
        $this->assertArrayNotHasKey('data', $result);
    }

    public function test_html_http_200_body_is_rejected(): void
    {
        Http::fake(['*/invoice/pdf' => Http::response(
            '<html><body>Provider error</body></html>',
            200,
            ['Content-Type' => 'text/html']
        )]);

        $result = $this->serviceWithToken()->getInvoicePdf([]);

        $this->assertFalse($result['success']);
        $this->assertArrayNotHasKey('data', $result);
    }

    private function serviceWithToken(): ApisPeruService
    {
        $service = new ApisPeruService();
        $property = new ReflectionProperty(ApisPeruService::class, 'token');
        $property->setValue($service, 'TOKEN-FAKE-LOCAL');

        return $service;
    }

    private function validPdf(): string
    {
        return "%PDF-1.7\n" . str_repeat('PDF-TEST-', 20) . "\n%%EOF";
    }
}
