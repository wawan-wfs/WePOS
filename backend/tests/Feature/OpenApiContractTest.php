<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class OpenApiContractTest extends TestCase
{
    private const METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /**
     * Every operation in docs/openapi.json must exist as a registered api/v1 route,
     * and every registered api/v1 route must be described in the spec.
     */
    public function test_spec_and_api_routes_match(): void
    {
        $fromRoutes = $this->routeSignatures();
        $fromSpec = $this->specSignatures();

        $this->assertNotEmpty($fromRoutes, 'Tidak ada route api/v1 yang terdaftar.');
        $this->assertSame([], array_values(array_diff($fromRoutes, $fromSpec)), 'Route api/v1 yang belum ada di docs/openapi.json.');
        $this->assertSame([], array_values(array_diff($fromSpec, $fromRoutes)), 'Operasi di docs/openapi.json yang tidak punya route api/v1.');
    }

    public function test_every_operation_is_documented(): void
    {
        $spec = $this->spec();
        $operationIds = [];

        foreach ($spec['paths'] as $path => $item) {
            foreach ($this->operations($item) as $method => $operation) {
                $label = strtoupper($method)." $path";

                $this->assertNotEmpty($operation['summary'] ?? null, "$label tanpa ringkasan.");
                $this->assertNotEmpty($operation['tags'] ?? null, "$label tanpa tag.");
                $this->assertNotEmpty($operation['operationId'] ?? null, "$label tanpa operationId.");
                $operationIds[] = $operation['operationId'];
                $this->assertNotEmpty($operation['responses'] ?? null, "$label tanpa responses.");

                foreach ($operation['responses'] as $status => $response) {
                    $this->assertMatchesRegularExpression('/^([1-5][0-9]{2}|default)$/', (string) $status, "$label punya status tidak sah: $status");
                    $response = isset($response['$ref']) ? $this->resolve($spec, $response['$ref']) : $response;
                    $this->assertNotEmpty($response['description'] ?? null, "$label respons $status tanpa description.");
                }
            }
        }

        $duplicates = array_keys(array_filter(array_count_values($operationIds), fn (int $count) => $count > 1));
        $this->assertSame([], $duplicates, 'operationId harus unik: '.implode(', ', $duplicates));
    }

    public function test_every_reference_resolves(): void
    {
        $spec = $this->spec();
        $missing = [];

        array_walk_recursive($spec, function ($value, $key) use ($spec, &$missing) {
            if ($key !== '$ref' || ! is_string($value) || ! str_starts_with($value, '#/')) {
                return;
            }

            if ($this->resolve($spec, $value) === null) {
                $missing[] = $value;
            }
        });

        $this->assertSame([], array_values(array_unique($missing)));
    }

    private function resolve(array $spec, string $ref): ?array
    {
        $node = $spec;

        foreach (explode('/', substr($ref, 2)) as $segment) {
            $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
            if (! is_array($node) || ! array_key_exists($segment, $node)) {
                return null;
            }
            $node = $node[$segment];
        }

        return is_array($node) ? $node : null;
    }

    private function spec(): array
    {
        $path = base_path('../docs/openapi.json');
        $this->assertFileExists($path, 'Spec OpenAPI tidak ditemukan di docs/openapi.json.');

        $decoded = json_decode((string) file_get_contents($path), true);
        $this->assertIsArray($decoded, 'docs/openapi.json bukan JSON yang sah: '.json_last_error_msg());

        return $decoded;
    }

    private function operations(array $pathItem): array
    {
        return array_intersect_key($pathItem, array_flip(self::METHODS));
    }

    private function routeSignatures(): array
    {
        $signatures = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/v1/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                $method = strtolower($method);
                if (in_array($method, self::METHODS, true)) {
                    $signatures[] = $method.' '.$this->normalize($uri);
                }
            }
        }

        sort($signatures);

        return $signatures;
    }

    private function specSignatures(): array
    {
        $spec = $this->spec();
        $prefix = rtrim($spec['servers'][0]['url'] ?? '', '/');
        $signatures = [];

        foreach ($spec['paths'] as $path => $item) {
            foreach (array_keys($this->operations($item)) as $method) {
                $signatures[] = $method.' '.$this->normalize($prefix.$path);
            }
        }

        sort($signatures);

        return $signatures;
    }

    /**
     * Path parameter names are free to differ between Laravel and the spec ({order} vs {id}),
     * so compare the shape of the path rather than the placeholder names.
     */
    private function normalize(string $path): string
    {
        return preg_replace('/\{[^}]+\}/', '{}', '/'.ltrim($path, '/'));
    }
}
