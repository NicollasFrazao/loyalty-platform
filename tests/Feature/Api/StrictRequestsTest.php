<?php

declare(strict_types=1);

use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Customer\OtpSender;
use App\Domain\Tenancy\Module;
use App\Http\Requests\Api\ApiRequest;
use App\Infrastructure\Persistence\Eloquent\CompanyCustomerRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyModuleRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\Eloquent\CustomerRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Customer\RecordingOtpSender;

use function Pest\Laravel\call;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\instance;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\travelTo;

/*
 * The customer API's requests are strict (TD-14, closed by #69): a body field or query parameter a
 * route does not name is a 422 with its own pointer or parameter, reported with the other invalid
 * fields, and a body that is not valid JSON is a 400. Nothing is written either way.
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    travelTo(new DateTimeImmutable('2026-11-25 12:00:00'));
    $sender = new RecordingOtpSender;
    instance(RecordingOtpSender::class, $sender);
    instance(OtpSender::class, $sender);
});

/**
 * Creates an active company that takes check-ins, followed by a customer signed in to the API.
 */
function strictCompany(): CompanyRecord
{
    $company = CompanyRecord::factory()->create();
    CompanyModuleRecord::query()->create(['company_id' => $company->id, 'module' => Module::CheckIn->value]);
    $customer = new CustomerRecord;
    $customer->forceFill(['phone' => '+5511912345678', 'phone_verified_at' => now()])->save();
    CompanyCustomerRecord::query()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'followed_at' => now()]);
    Sanctum::actingAs($customer);

    return $company;
}

/**
 * Sends a body as written, so it can be JSON that does not parse.
 *
 * @param  array<string, string>  $server  Server variables to add (`HTTP_IF_MATCH`).
 * @return TestResponse<Response>
 */
function sendRaw(string $method, string $uri, string $body, string $contentType = 'application/json', array $server = []): TestResponse
{
    return call($method, $uri, [], [], [], ['CONTENT_TYPE' => $contentType, 'HTTP_ACCEPT' => 'application/json', ...$server], $body);
}

/**
 * Sends a merge patch of `/me` with the current `ETag` as `If-Match`.
 *
 * @param  array<string, mixed>  $body  The patch.
 * @return TestResponse<Response>
 */
function strictPatch(array $body): TestResponse
{
    $tag = (string) getJson('/api/v1/me')->assertOk()->headers->get('ETag');

    return patchJson('/api/v1/me', $body, ['CONTENT_TYPE' => 'application/merge-patch+json', 'If-Match' => $tag]);
}

/**
 * Asks for a code for the phone and returns it.
 *
 * @throws InvalidCustomerData when the phone is refused.
 */
function strictCode(string $phone): string
{
    postJson('/api/v1/auth/codes', ['phone' => $phone])->assertCreated();

    return app(RecordingOtpSender::class)->codeFor($phone);
}

it('refuses a field that a route does not name, and writes nothing', function (): void {
    expect(invalidFields(postJson('/api/v1/auth/codes', ['phone' => '+5511912345678', 'nmae' => 'Ana'])))
        ->toBe(['/nmae' => [ApiRequest::UNKNOWN]])
        ->and(DB::table('one_time_codes')->count())->toBe(0);

    $code = strictCode('+5511912345678');

    expect(invalidFields(postJson('/api/v1/auth/tokens', ['phone' => '+5511912345678', 'code' => $code, 'device' => 'Pixel 9', 'remember' => true])))
        ->toBe(['/remember' => [ApiRequest::UNKNOWN]])
        ->and(DB::table('customers')->count())->toBe(0)
        ->and(DB::table('personal_access_tokens')->count())->toBe(0);

    $company = strictCompany();

    expect(invalidFields(strictPatch(['nmae' => 'Ana'])))->toBe(['/nmae' => [ApiRequest::UNKNOWN]])
        ->and(invalidFields(postJson("/api/v1/me/followed-companies/{$company->id}/check-ins", ['place' => 'bar'])))->toBe(['/place' => [ApiRequest::UNKNOWN]])
        ->and(DB::table('check_ins')->count())->toBe(0);
    getJson('/api/v1/me')->assertJsonPath('name', null);
});

it('refuses a field nested in an object with its full pointer', function (): void {
    $company = strictCompany();
    $location = ['latitude' => -23.5616, 'longitude' => -46.6559, 'altitude' => 760];

    expect(invalidFields(postJson("/api/v1/me/followed-companies/{$company->id}/check-ins", ['location' => $location])))
        ->toBe(['/location/altitude' => [ApiRequest::UNKNOWN]])
        ->and(DB::table('check_ins')->count())->toBe(0);
});

it('lists an unknown field with the invalid ones in a single answer', function (): void {
    $company = strictCompany();

    expect(array_keys(invalidFields(postJson('/api/v1/auth/codes', ['phone' => 123, 'nmae' => 'Ana']))))->toBe(['/phone', '/nmae'])
        ->and(array_keys(invalidFields(postJson('/api/v1/auth/tokens', ['phone' => '+5511912345678', 'code' => '12ab56', 'device' => 'x', 'remember' => true]))))
        ->toBe(['/code', '/remember'])
        ->and(array_keys(invalidFields(strictPatch(['name' => 7, 'nmae' => 'Ana']))))->toBe(['/name', '/nmae'])
        ->and(array_keys(invalidFields(postJson("/api/v1/me/followed-companies/{$company->id}/check-ins", ['location' => ['latitude' => 91, 'longitude' => 0, 'altitude' => 1]]))))
        ->toBe(['/location/latitude', '/location/altitude'])
        ->and(array_keys(invalidFields(getJson('/api/v1/me/followed-companies?limit=0&sort=name'))))->toBe(['limit', 'sort']);
});

it('names an unknown query parameter by its parameter, on a route of any method', function (): void {
    $company = strictCompany();

    $response = getJson('/api/v1/me/followed-companies?sort=name');

    expect(invalidFields($response))->toBe(['sort' => [ApiRequest::UNKNOWN]]);
    $response->assertJsonPath('errors.0.parameter', 'sort')->assertJsonMissingPath('errors.0.pointer');
    expect(invalidFields(postJson("/api/v1/me/followed-companies/{$company->id}/check-ins?dry_run=1")))->toBe(['dry_run' => [ApiRequest::UNKNOWN]])
        ->and(DB::table('check_ins')->count())->toBe(0);
});

it('refuses any input on a route that reads none', function (): void {
    $company = strictCompany();
    $other = CompanyRecord::factory()->create();

    expect(invalidFields(getJson('/api/v1/me?fields=name')))->toBe(['fields' => [ApiRequest::UNKNOWN]])
        ->and(invalidFields(getJson("/api/v1/me/followed-companies/{$company->id}/level?at=now")))->toBe(['at' => [ApiRequest::UNKNOWN]])
        ->and(invalidFields(putJson("/api/v1/me/followed-companies/{$other->id}", ['notify' => true])))->toBe(['/notify' => [ApiRequest::UNKNOWN]])
        ->and(invalidFields(deleteJson("/api/v1/me/followed-companies/{$company->id}", ['reason' => 'moved'])))->toBe(['/reason' => [ApiRequest::UNKNOWN]])
        ->and(invalidFields(deleteJson('/api/v1/me', ['reason' => 'moved'])))->toBe(['/reason' => [ApiRequest::UNKNOWN]])
        ->and(DB::table('company_customers')->pluck('company_id')->all())->toBe([$company->id])
        ->and(DB::table('customers')->whereNotNull('phone')->count())->toBe(1);
});

it('answers 400 to a body that is not valid JSON, and writes nothing', function (string $method, string $uri, string $contentType): void {
    $company = strictCompany();
    $uri = str_replace('{company}', (string) $company->id, $uri);
    $before = DB::table('customers')->first(['name']);

    assertProblem(sendRaw($method, $uri, '{"name":', $contentType, ['HTTP_IF_MATCH' => '*']), 400, 'invalid_request')
        ->assertJsonPath('detail', 'The request cannot be read.');

    expect(DB::table('one_time_codes')->count())->toBe(0)
        ->and(DB::table('check_ins')->count())->toBe(0)
        ->and(DB::table('personal_access_tokens')->count())->toBe(0)
        ->and(DB::table('customers')->first(['name']))->toEqual($before);
})->with([
    ['POST', '/api/v1/auth/codes', 'application/json'],
    ['POST', '/api/v1/auth/tokens', 'application/json'],
    ['PATCH', '/api/v1/me', 'application/merge-patch+json'],
    ['POST', '/api/v1/me/followed-companies/{company}/check-ins', 'application/json'],
    ['PUT', '/api/v1/me/followed-companies/{company}', 'application/json'],
]);

it('keeps reading an empty body where the route needs no field', function (): void {
    $company = strictCompany();

    sendRaw('POST', "/api/v1/me/followed-companies/{$company->id}/check-ins", '')->assertCreated();

    expect(DB::table('check_ins')->count())->toBe(1);
});

it('still erases a field sent as null in a merge patch, and accepts what it accepted before', function (): void {
    $company = strictCompany();

    strictPatch(['name' => 'Ana', 'birth_date' => '1990-05-17', 'document' => '529.982.247-25'])->assertOk();
    strictPatch(['name' => null])->assertOk()->assertJsonPath('name', null)->assertJsonPath('birth_date', '1990-05-17');
    expect(invalidFields(strictPatch(['document' => null, 'nickname' => null])))->toBe(['/nickname' => [ApiRequest::UNKNOWN]]);
    getJson('/api/v1/me')->assertJsonPath('document', '52998224725');

    getJson('/api/v1/me/followed-companies?limit=1')->assertOk()->assertJsonPath('data.0.id', $company->id);
    postJson("/api/v1/me/followed-companies/{$company->id}/check-ins", ['location' => null])->assertCreated();
});
