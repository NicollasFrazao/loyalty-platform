<?php

declare(strict_types=1);

use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Customer\OtpSender;
use App\Domain\Tenancy\Role;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\Eloquent\User;
use Illuminate\Auth\AuthManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Customer\RecordingOtpSender;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\instance;
use function Pest\Laravel\json;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\travelTo;

/*
 * L2's checklist: a customer signs up by phone, follows a company and deletes the account; the code
 * expires and is rate-limited. The phone receives its codes through a recording sender.
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    travelTo(new DateTimeImmutable('2026-11-25 12:00:00'));
    $sender = new RecordingOtpSender;
    instance(RecordingOtpSender::class, $sender);
    instance(OtpSender::class, $sender);
});

/**
 * Returns the code the phone received last.
 *
 * @throws InvalidCustomerData when the phone is refused.
 */
function codeSentTo(string $phone): string
{
    return app(RecordingOtpSender::class)->codeFor($phone);
}

/**
 * Asks for a code and opens a session with it.
 *
 * @return TestResponse<Response>
 *
 * @throws InvalidCustomerData when the phone is refused.
 */
function signUpByPhone(string $phone): TestResponse
{
    postJson('/api/v1/auth/codes', ['phone' => $phone])->assertCreated();

    return postJson('/api/v1/auth/tokens', ['phone' => $phone, 'code' => codeSentTo($phone), 'device' => 'Pixel 9']);
}

/**
 * Returns the token a session answer carries.
 *
 * @param  TestResponse<Response>  $response  The answer of `POST /api/v1/auth/tokens`.
 *
 * @throws UnexpectedValueException when it carries none.
 */
function tokenOf(TestResponse $response): string
{
    $token = $response->assertCreated()->assertHeader('Location', url('/api/v1/auth/tokens/current'))->json('token');

    return is_string($token) ? $token : throw new UnexpectedValueException('No token in the answer.');
}

/**
 * Signs the phone up, or in, and returns the session's token.
 *
 * @throws UnexpectedValueException when the answer carries no token.
 * @throws InvalidCustomerData when the phone is refused.
 */
function tokenFor(string $phone): string
{
    return tokenOf(signUpByPhone($phone));
}

/**
 * Builds the bearer header of a token, for the next request; the guards forget the last request's
 * customer.
 *
 * @return array{Authorization: string}
 */
function bearer(string $token): array
{
    app(AuthManager::class)->forgetGuards();

    return ['Authorization' => "Bearer {$token}"];
}

/**
 * Returns the `ETag` of the customer's `/me`, as `GET /me` answers it now.
 *
 * @throws UnexpectedValueException when the answer carries none.
 */
function currentTag(string $token): string
{
    $tag = getJson('/api/v1/me', bearer($token))->assertOk()->headers->get('ETag');

    return is_string($tag) ? $tag : throw new UnexpectedValueException('No ETag on /me.');
}

/**
 * Sends a merge-patch of the customer's profile, with `If-Match` set to the current `ETag` unless
 * the headers name another.
 *
 * @param  array<string, mixed>  $body  The patch.
 * @param  array<string, string>  $headers  Headers to add or override (`If-Match`, `CONTENT_TYPE`).
 * @return TestResponse<Response>
 *
 * @throws UnexpectedValueException when `GET /me` carries no `ETag`.
 */
function patchMe(string $token, array $body, array $headers = []): TestResponse
{
    $headers = ['CONTENT_TYPE' => 'application/merge-patch+json', 'If-Match' => $headers['If-Match'] ?? currentTag($token), ...$headers];

    return patchJson('/api/v1/me', $body, [...bearer($token), ...$headers]);
}

it('signs a customer up by phone, follows a company and deletes the account', function (): void {
    $bar = CompanyRecord::factory()->create(['name' => 'Corner Bar']);
    $token = tokenOf(signUpByPhone('+55 11 91234-5678')->assertJsonPath('token_type', 'Bearer'));

    // Sanctum's tokens are "<id>|<prefix><secret>"; the prefix lets a secret scanner find a leaked one.
    expect($token)->toMatch('/^\d+\|loyalty_\w{40}/');

    $id = getJson('/api/v1/me', bearer($token))->json('id');

    getJson('/api/v1/me', bearer($token))->assertOk()->assertExactJson([
        'id' => $id,
        'phone' => '+5511912345678',
        'phone_verified_at' => '2026-11-25T12:00:00+00:00',
        'name' => null,
        'birth_date' => null,
        'document' => null,
    ]);
    patchMe($token, ['name' => 'Maria Souza', 'birth_date' => '1990-05-17', 'document' => '529.982.247-25'])
        ->assertOk()->assertJsonPath('document', '52998224725');
    putJson("/api/v1/me/followed-companies/{$bar->id}", [], bearer($token))->assertNoContent();
    putJson("/api/v1/me/followed-companies/{$bar->id}", [], bearer($token))->assertNoContent();
    getJson('/api/v1/me/followed-companies', bearer($token))->assertOk()
        ->assertExactJson(['data' => [['id' => $bar->id, 'name' => 'Corner Bar']], 'next_cursor' => null]);

    deleteJson('/api/v1/me', [], bearer($token))->assertNoContent();

    getJson('/api/v1/me', bearer($token))->assertUnauthorized();
    expect(DB::table('customers')->where('id', $id)->value('phone'))->toBeNull()
        ->and(DB::table('company_customers')->count())->toBe(0)
        ->and(DB::table('personal_access_tokens')->count())->toBe(0);
});

it('signs the same customer in again, and a deleted phone up as a new customer', function (): void {
    $first = tokenFor('+5511912345678');
    $id = getJson('/api/v1/me', bearer($first))->json('id');
    travel(20)->minutes();
    $second = tokenFor('+5511912345678');

    getJson('/api/v1/me', bearer($second))->assertJsonPath('id', $id);
    deleteJson('/api/v1/auth/tokens/current', [], bearer($first))->assertNoContent();
    getJson('/api/v1/me', bearer($first))->assertUnauthorized();
    deleteJson('/api/v1/me', [], bearer($second))->assertNoContent();
    travel(20)->minutes();

    expect(getJson('/api/v1/me', bearer(tokenFor('+5511912345678')))->json('id'))->not->toBe($id);
});

it('refuses a code once it expired, and a wrong code without telling why', function (): void {
    postJson('/api/v1/auth/codes', ['phone' => '+5511912345678'])->assertCreated();
    $code = codeSentTo('+5511912345678');
    $wrong = $code === '000000' ? '111111' : '000000';

    $refused = invalidFields(postJson('/api/v1/auth/tokens', ['phone' => '+5511912345678', 'code' => $wrong, 'device' => 'Pixel 9']));
    travel(5)->minutes();
    $expired = invalidFields(postJson('/api/v1/auth/tokens', ['phone' => '+5511912345678', 'code' => $code, 'device' => 'Pixel 9']));

    expect($refused)->toBe(['/code' => ['The code is wrong, expired or used up; ask for a new one.']])
        ->and($expired)->toBe($refused)
        ->and(DB::table('customers')->count())->toBe(0);
});

it('sends a phone three codes in fifteen minutes', function (): void {
    for ($sent = 1; $sent <= 3; $sent++) {
        postJson('/api/v1/auth/codes', ['phone' => '+5511912345678'])->assertCreated();
    }

    postJson('/api/v1/auth/codes', ['phone' => '+5511912345678'])->assertTooManyRequests()->assertHeader('Retry-After', '900');
    travel(15)->minutes();
    postJson('/api/v1/auth/codes', ['phone' => '+5511912345678'])->assertCreated();
});

it('limits the code requests of an address, whatever the phones', function (): void {
    foreach (range(1, 10) as $phone) {
        postJson('/api/v1/auth/codes', ['phone' => '+55119123456'.str_pad((string) $phone, 2, '0', STR_PAD_LEFT)])->assertCreated();
    }

    postJson('/api/v1/auth/codes', ['phone' => '+5511912345699'])->assertTooManyRequests();
});

it('refuses invalid input with the field that is wrong', function (): void {
    $token = tokenFor('+5511912345678');

    expect(invalidFields(postJson('/api/v1/auth/codes', ['phone' => '11 91234-5678'])))->toHaveKeys(['/phone'])
        ->and(invalidFields(postJson('/api/v1/auth/tokens', ['phone' => '+5511912345678', 'code' => '12ab56', 'device' => 'x'])))->toHaveKeys(['/code'])
        ->and(invalidFields(postJson('/api/v1/auth/tokens', ['phone' => '119', 'code' => '123456', 'device' => 'x'])))->toHaveKeys(['/phone'])
        ->and(invalidFields(patchMe($token, ['birth_date' => '2030-01-01'])))->toHaveKeys(['/birth_date'])
        ->and(invalidFields(patchMe($token, ['document' => '123.456.789-00'])))->toHaveKeys(['/document']);
});

it('refuses to follow a company that does not exist or is suspended', function (): void {
    $suspended = CompanyRecord::factory()->create(['status' => 'suspended']);
    $token = tokenFor('+5511912345678');

    putJson('/api/v1/me/followed-companies/999', [], bearer($token))->assertNotFound();
    putJson("/api/v1/me/followed-companies/{$suspended->id}", [], bearer($token))->assertNotFound();
    deleteJson("/api/v1/me/followed-companies/{$suspended->id}", [], bearer($token))->assertNoContent();
});

it('answers 401 to a request without a token', function (string $method, string $uri): void {
    // A body in the route's own media type, so the request is not refused for it first.
    $contentType = $method === 'PATCH' ? 'application/merge-patch+json' : 'application/json';

    assertProblem(json($method, $uri, [], ['CONTENT_TYPE' => $contentType]), 401, 'unauthenticated')
        ->assertHeader('WWW-Authenticate', 'Bearer')
        ->assertJsonPath('detail', 'The request has no token, or its token is revoked or expired.');
})->with([
    ['GET', '/api/v1/me'],
    ['PATCH', '/api/v1/me'],
    ['DELETE', '/api/v1/me'],
    ['DELETE', '/api/v1/auth/tokens/current'],
    ['GET', '/api/v1/me/followed-companies'],
    ['PUT', '/api/v1/me/followed-companies/1'],
    ['DELETE', '/api/v1/me/followed-companies/1'],
]);

it('answers 404 problem details on the auth paths of before the rename', function (string $method, string $uri): void {
    assertProblem(json($method, $uri, ['phone' => '+5511912345678']), 404, 'not_found');
})->with([
    ['POST', '/api/v1/auth/code'],
    ['POST', '/api/v1/auth/token'],
    ['DELETE', '/api/v1/auth/token'],
]);

it('answers 404 problem details on the follow paths of before the rename', function (string $method, string $uri): void {
    $company = CompanyRecord::factory()->create();
    $token = tokenFor('+5511912345678');
    putJson("/api/v1/me/followed-companies/{$company->id}", [], bearer($token))->assertNoContent();

    assertProblem(json($method, str_replace('{company}', (string) $company->id, $uri), [], bearer($token)), 404, 'not_found');
})->with([
    ['GET', '/api/v1/me/companies'],
    ['PUT', '/api/v1/me/companies/{company}'],
    ['DELETE', '/api/v1/me/companies/{company}'],
    ['POST', '/api/v1/me/companies/{company}/check-ins'],
    ['GET', '/api/v1/me/companies/{company}/level'],
]);

it('creates a code with the same empty answer whether the phone has an account or not', function (): void {
    tokenFor('+5511912345678');

    foreach (['+5511912345678', '+5511987654321'] as $phone) {
        postJson('/api/v1/auth/codes', ['phone' => $phone])->assertCreated()
            ->assertNoContent(201)
            ->assertHeaderMissing('Location');
    }
});

it('does not open the API to a staff member signed in to the back office', function (): void {
    $owner = User::factory()->withRole(Role::Owner)->create(['company_id' => CompanyRecord::factory()->create()->id]);

    assertProblem(actingAs($owner)->getJson('/api/v1/me'), 401, 'unauthenticated');
});

it('keeps each customer to their own account', function (): void {
    $bar = CompanyRecord::factory()->create();
    $maria = tokenFor('+5511912345678');
    $joao = tokenFor('+5521987654321');

    putJson("/api/v1/me/followed-companies/{$bar->id}", [], bearer($maria))->assertNoContent();
    patchMe($maria, ['name' => 'Maria'])->assertOk();

    getJson('/api/v1/me', bearer($joao))->assertJsonPath('name', null)->assertJsonPath('phone', '+5521987654321');
    getJson('/api/v1/me/followed-companies', bearer($joao))->assertExactJson(['data' => [], 'next_cursor' => null]);
});

it('pages the companies followed, with the next cursor in the body and in a Link header', function (): void {
    $token = tokenFor('+5511912345678');
    $companies = [CompanyRecord::factory()->create(), CompanyRecord::factory()->create(), CompanyRecord::factory()->create()];

    foreach ($companies as $company) {
        putJson("/api/v1/me/followed-companies/{$company->id}", [], bearer($token))->assertNoContent();
        travel(1)->minutes();
    }

    $first = getJson('/api/v1/me/followed-companies?limit=2', bearer($token))->assertOk()
        ->assertJsonPath('data.0.id', $companies[0]->id)
        ->assertJsonPath('data.1.id', $companies[1]->id)
        ->assertJsonCount(2, 'data');
    $cursor = $first->json('next_cursor');
    $cursor = is_string($cursor) ? $cursor : '';

    expect($cursor)->toMatch('/^[A-Za-z0-9_-]+$/')
        ->and($first->headers->get('Link'))->toBe('<'.url('/api/v1/me/followed-companies').'?cursor='.$cursor.'&limit=2>; rel="next"');

    $last = getJson("/api/v1/me/followed-companies?limit=2&cursor={$cursor}", bearer($token))->assertOk()
        ->assertExactJson(['data' => [['id' => $companies[2]->id, 'name' => $companies[2]->name]], 'next_cursor' => null]);

    expect($last->headers->has('Link'))->toBeFalse();
});

it('refuses a limit or a cursor it cannot use, naming the parameter', function (string $query, string $parameter): void {
    expect(invalidFields(getJson("/api/v1/me/followed-companies?{$query}", bearer(tokenFor('+5511912345678')))))->toHaveKey($parameter);
})->with([
    'limit zero' => ['limit=0', 'limit'],
    'limit over the maximum' => ['limit=201', 'limit'],
    'limit not a number' => ['limit=two', 'limit'],
    'cursor not base64url' => ['cursor=not%20a%20cursor', 'cursor'],
    'cursor not a position' => ['cursor=bm90IGEgcG9zaXRpb24', 'cursor'],
    'cursor naming company zero' => ['cursor=MTc5NTYwODAwMC4wMDAwMDA6MA', 'cursor'],
]);

it('keeps the customer data out of every cache', function (string $uri): void {
    $cacheControl = getJson($uri, bearer(tokenFor('+5511912345678')))->assertOk()->headers->get('Cache-Control');

    expect(explode(', ', (string) $cacheControl))->toEqualCanonicalizing(['private', 'no-store']);
})->with(['/api/v1/me', '/api/v1/me/followed-companies']);

it('tags /me with an ETag, and answers 304 while it names the current one', function (): void {
    $token = tokenFor('+5511912345678');
    $tag = currentTag($token);

    expect($tag)->toMatch('/^"[0-9a-f]{32}"$/');

    $notModified = getJson('/api/v1/me', [...bearer($token), 'If-None-Match' => $tag])
        ->assertStatus(304)
        ->assertHeader('ETag', $tag);

    expect($notModified->baseResponse->getContent())->toBe('')
        ->and(explode(', ', (string) $notModified->headers->get('Cache-Control')))->toEqualCanonicalizing(['private', 'no-store']);
    getJson('/api/v1/me', [...bearer($token), 'If-None-Match' => '"other", '.$tag])->assertStatus(304);

    $changed = patchMe($token, ['name' => 'Maria'])->assertOk();
    $newTag = (string) $changed->headers->get('ETag');

    expect($newTag)->toMatch('/^"[0-9a-f]{32}"$/')
        ->and($newTag)->not->toBe($tag)
        ->and(currentTag($token))->toBe($newTag);
    getJson('/api/v1/me', [...bearer($token), 'If-None-Match' => $tag])
        ->assertOk()
        ->assertHeader('ETag', $newTag)
        ->assertJsonPath('name', 'Maria');
});

it('merges a patch onto the profile: a field left out keeps its value, null erases it', function (): void {
    $token = tokenFor('+5511912345678');

    patchMe($token, ['name' => 'Maria Souza'])->assertOk()->assertJsonPath('name', 'Maria Souza');
    patchMe($token, ['birth_date' => '1990-05-17'])->assertOk()
        ->assertJsonPath('name', 'Maria Souza')
        ->assertJsonPath('birth_date', '1990-05-17');
    patchMe($token, ['name' => null])->assertOk()
        ->assertJsonPath('name', null)
        ->assertJsonPath('birth_date', '1990-05-17');
    patchMe($token, [], ['If-Match' => '*'])->assertOk()->assertJsonPath('birth_date', '1990-05-17');
});

it('refuses a patch without If-Match, with a stale one, or as plain JSON', function (): void {
    $token = tokenFor('+5511912345678');
    $stale = currentTag($token);
    patchMe($token, ['name' => 'Maria'])->assertOk();

    assertProblem(patchJson('/api/v1/me', ['name' => 'João'], [...bearer($token), 'CONTENT_TYPE' => 'application/merge-patch+json']), 428, 'precondition_required');
    assertProblem(patchMe($token, ['name' => 'João'], ['If-Match' => $stale]), 412, 'precondition_failed');
    assertProblem(patchMe($token, ['name' => 'João'], ['If-Match' => 'W/'.currentTag($token)]), 412, 'precondition_failed');
    assertProblem(patchMe($token, ['name' => 'João'], ['CONTENT_TYPE' => 'application/json']), 415, 'unsupported_media_type');

    getJson('/api/v1/me', bearer($token))->assertJsonPath('name', 'Maria');
});
