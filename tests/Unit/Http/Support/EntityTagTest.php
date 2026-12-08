<?php

declare(strict_types=1);

use App\Http\Problems\ProblemCode;
use App\Http\Problems\ProblemException;
use App\Http\Support\EntityTag;

/**
 * Returns the code of the problem `If-Match` raises against the tag, or null when it lets the
 * change through.
 */
function ifMatchProblem(EntityTag $tag, ?string $ifMatch): ?ProblemCode
{
    try {
        $tag->assertMatchedBy($ifMatch);
    } catch (ProblemException $problem) {
        return $problem->problem->code;
    }

    return null;
}

it('tags a representation with a strong hash that changes with it', function (): void {
    $tag = EntityTag::of(['id' => 1, 'name' => 'Maria']);

    expect($tag->value)->toMatch('/^"[0-9a-f]{32}"$/')
        ->and(EntityTag::of(['id' => 1, 'name' => 'Maria']))->toEqual($tag)
        ->and(EntityTag::of(['id' => 1, 'name' => 'João'])->value)->not->toBe($tag->value);
});

it('lets a change through only when If-Match names the tag, strongly', function (): void {
    $tag = EntityTag::of(['id' => 1]);

    expect(ifMatchProblem($tag, $tag->value))->toBeNull()
        ->and(ifMatchProblem($tag, '"other", '.$tag->value))->toBeNull()
        ->and(ifMatchProblem($tag, '*'))->toBeNull()
        ->and(ifMatchProblem($tag, null))->toBe(ProblemCode::PreconditionRequired)
        ->and(ifMatchProblem($tag, '"other"'))->toBe(ProblemCode::PreconditionFailed)
        ->and(ifMatchProblem($tag, 'W/'.$tag->value))->toBe(ProblemCode::PreconditionFailed);
});
