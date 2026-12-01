<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Http;

class ApisPeruService
{
    protected string $baseUrl;

    protected ?string $token = null;

    protected InvoiceArtifactService $artifactService;

    public function __construct(?InvoiceArtifactService $artifactService = null)
    {
        $this->baseUrl = 'https://facturacion.apisperu.com/api/v1';
        $this->artifactService = $artifactService ?? new InvoiceArtifactService();
    }

    /*
    |--------------------------------------------------------------------------
    | SELECCIONAR TOKEN SEGÚN EMPRESA / RUC
    |--------------------------------------------------------------------------
    */
    public function useCompanyRuc(?string $ruc): self
    {
        $ruc = trim((string) $ruc);

        $token = match ($ruc) {

            env('APISPERU_RUC_KREA') => env('APISPERU_TOKEN_KREA'),

            env('APISPERU_RUC_FARJE') => env('APISPERU_TOKEN_FARJE'),

            env('APISPERU_RUC_BARRIO_FINO') => env('APISPERU_TOKEN_BARRIO_FINO'),

            default => null,
        };

        if (!$token) {
            throw new Exception(
                'No existe token APISPERU configurado para el RUC: ' . $ruc
            );
        }

        $this->token = $token;

        return $this;
    }

    /*
    |--------------------------------------------------------------------------
    | CLIENTE HTTP
    |--------------------------------------------------------------------------
    */
    protected function client()
    {
        if (!$this->token) {
            throw new Exception(
                'No se ha seleccionado un token APISPERU para la empresa emisora.'
            );
        }

        return Http::withToken($this->token)
            ->acceptJson();
    }

    protected function binaryClient(string $accept)
    {
        if (!$this->token) {
            throw new Exception(
                'No se ha seleccionado un token APISPERU para la empresa emisora.'
            );
        }

        return Http::withToken($this->token)
            ->accept($accept);
    }

    /*
    |--------------------------------------------------------------------------
    | EMPRESAS APISPERU
    |--------------------------------------------------------------------------
    */
    public function getCompanies(?string $ruc = null): array
    {
        try {

            if ($ruc) {
                $this->useCompanyRuc($ruc);
            } else {
                $this->useCompanyRuc(env('APISPERU_RUC_KREA'));
            }

            $response = $this->client()
                ->get("{$this->baseUrl}/companies");

            if (!$response->successful()) {
                throw new Exception('Error APISPERU: ' . $response->body());
            }

            return [
                'success' => true,
                'data' => $response->json(),
            ];
        } catch (Exception $e) {

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ENVIAR COMPROBANTE
    |--------------------------------------------------------------------------
    */
    public function sendInvoice(array $payload): array
    {
        $endpoint = "{$this->baseUrl}/invoice/send";

        try {
            $response = $this->client()
                ->post($endpoint, $payload);

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'message' => 'Error APISPERU: ' . $response->body(),
                    'endpoint' => $endpoint,
                    'http_status' => $response->status(),
                    'response_body' => $response->body(),
                    'response_json' => $response->json(),
                    'error_message' => $response->body(),
                    'exception_message' => null,
                ];
            }

            return [
                'success' => true,
                'data' => $response->json(),
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'response_body' => $response->body(),
                'response_json' => $response->json(),
                'error_message' => null,
                'exception_message' => null,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'endpoint' => $endpoint,
                'http_status' => null,
                'response_body' => null,
                'response_json' => null,
                'error_message' => null,
                'exception_message' => $e->getMessage(),
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CONSULTAR ESTADO DE COMPROBANTE
    |--------------------------------------------------------------------------
    | Se usa antes de cualquier reintento para evitar duplicar un CPE que
    | SUNAT pudo haber recibido aunque LoteSys haya perdido la respuesta.
    */
    public function getInvoiceStatus(
        string $tipo,
        string $serie,
        string $numero,
        string $ruc
    ): array {
        $endpoint = "{$this->baseUrl}/invoice/status";

        try {
            $this->useCompanyRuc($ruc);

            $response = $this->client()
                ->get($endpoint, [
                    'tipo' => $tipo,
                    'serie' => $serie,
                    'numero' => $numero,
                    'ruc' => $ruc,
                ]);

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'message' => 'Error APISPERU al consultar estado: ' . $response->body(),
                    'endpoint' => $endpoint,
                    'http_status' => $response->status(),
                    'response_body' => $response->body(),
                    'response_json' => $response->json(),
                    'error_message' => $response->body(),
                    'exception_message' => null,
                ];
            }

            return [
                'success' => true,
                'data' => $response->json(),
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'response_body' => $response->body(),
                'response_json' => $response->json(),
                'error_message' => null,
                'exception_message' => null,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'endpoint' => $endpoint,
                'http_status' => null,
                'response_body' => null,
                'response_json' => null,
                'error_message' => null,
                'exception_message' => $e->getMessage(),
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ENVIAR NOTA DE CRÉDITO / DÉBITO
    |--------------------------------------------------------------------------
    */
    public function sendNote(array $payload): array
    {
        $endpoint = "{$this->baseUrl}/note/send";

        try {
            $response = $this->client()
                ->post($endpoint, $payload);

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'message' => 'Error APISPERU: ' . $response->body(),
                    'endpoint' => $endpoint,
                    'http_status' => $response->status(),
                    'response_body' => $response->body(),
                    'response_json' => $response->json(),
                    'error_message' => $response->body(),
                    'exception_message' => null,
                ];
            }

            return [
                'success' => true,
                'data' => $response->json(),
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'response_body' => $response->body(),
                'response_json' => $response->json(),
                'error_message' => null,
                'exception_message' => null,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'endpoint' => $endpoint,
                'http_status' => null,
                'response_body' => null,
                'response_json' => null,
                'error_message' => null,
                'exception_message' => $e->getMessage(),
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | PDF NOTA DE CRÉDITO / DÉBITO
    |--------------------------------------------------------------------------
    */
    public function getNotePdf(array $payload): array
    {
        $endpoint = "{$this->baseUrl}/note/pdf";

        try {
            $response = $this->client()
                ->post($endpoint, $payload);

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'message' => 'Error APISPERU PDF Nota: ' . $response->body(),
                    'endpoint' => $endpoint,
                    'http_status' => $response->status(),
                    'response_body' => $response->body(),
                    'response_json' => $response->json(),
                    'error_message' => $response->body(),
                    'exception_message' => null,
                ];
            }

            return [
                'success' => true,
                'data' => $response->body(),
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'response_body' => null,
                'response_json' => null,
                'error_message' => null,
                'exception_message' => null,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'endpoint' => $endpoint,
                'http_status' => null,
                'response_body' => null,
                'response_json' => null,
                'error_message' => null,
                'exception_message' => $e->getMessage(),
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | XML NOTA DE CRÉDITO / DÉBITO
    |--------------------------------------------------------------------------
    */
    public function getNoteXml(array $payload): array
    {
        $endpoint = "{$this->baseUrl}/note/xml";

        try {
            $response = $this->client()
                ->post($endpoint, $payload);

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'message' => 'Error APISPERU XML Nota: ' . $response->body(),
                    'endpoint' => $endpoint,
                    'http_status' => $response->status(),
                    'response_body' => $response->body(),
                    'response_json' => $response->json(),
                    'error_message' => $response->body(),
                    'exception_message' => null,
                ];
            }

            return [
                'success' => true,
                'data' => $response->body(),
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'response_body' => null,
                'response_json' => null,
                'error_message' => null,
                'exception_message' => null,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'endpoint' => $endpoint,
                'http_status' => null,
                'response_body' => null,
                'response_json' => null,
                'error_message' => null,
                'exception_message' => $e->getMessage(),
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | PDF
    |--------------------------------------------------------------------------
    */
    public function getInvoicePdf(array $payload): array
    {
        $endpoint = "{$this->baseUrl}/invoice/pdf";

        try {

            $response = $this->binaryClient('application/pdf')
                ->post($endpoint, $payload);

            $body = $response->body();
            $contentType = $response->header('Content-Type');
            $size = strlen($body);

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'message' => 'APISPERU no pudo generar el PDF.',
                    'endpoint' => $endpoint,
                    'http_status' => $response->status(),
                    'content_type' => $contentType,
                    'size' => $size,
                ];
            }

            if (! $this->artifactService->isValidPdfBinary($body)) {
                return [
                    'success' => false,
                    'message' => 'APISPERU respondió sin un PDF válido.',
                    'endpoint' => $endpoint,
                    'http_status' => $response->status(),
                    'content_type' => $contentType,
                    'size' => $size,
                ];
            }

            return [
                'success' => true,
                'data' => $body,
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'content_type' => $contentType,
                'size' => $size,
            ];
        } catch (Exception $e) {

            return [
                'success' => false,
                'message' => $e->getMessage(),
                'endpoint' => $endpoint,
                'http_status' => null,
                'content_type' => null,
                'size' => null,
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | XML
    |--------------------------------------------------------------------------
    */
    public function getInvoiceXml(array $payload): array
    {
        try {

            $response = $this->client()
                ->post("{$this->baseUrl}/invoice/xml", $payload);

            if (!$response->successful()) {
                throw new Exception('Error APISPERU XML: ' . $response->body());
            }

            return [
                'success' => true,
                'data' => $response->body(),
            ];
        } catch (Exception $e) {

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
}
