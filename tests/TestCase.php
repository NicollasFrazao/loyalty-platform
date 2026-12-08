<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use JsonException;
use Override;
use Tests\Support\OpenApi\ResponseValidator;

/**
 * The base of every feature test, which boots the application with the testing environment of
 * phpunit.xml and checks every response of the customer API against docs/api/openapi.json (ADR
 * 0005), so an undocumented status, header or field fails the test that met it.
 */
abstract class TestCase extends BaseTestCase
{
    /**
     * The validator of the document, read once for the whole run.
     */
    private static ?ResponseValidator $contract = null;

    /**
     * The test response, after the contract check when the request was for the customer API.
     *
     * @param  Response  $response  The response the application gave.
     * @param  Request  $request  The request it answered.
     * @return TestResponse<Response>
     *
     * @throws JsonException when the document or the body is not JSON.
     */
    #[Override]
    protected function createTestResponse($response, $request): TestResponse
    {
        $testResponse = parent::createTestResponse($response, $request);

        if (str_starts_with($request->getPathInfo(), '/api/v1/')) {
            self::$contract ??= ResponseValidator::of(base_path('docs/api/openapi.json'));
            self::$contract->validate($request, $testResponse);
        }

        return $testResponse;
    }
}
