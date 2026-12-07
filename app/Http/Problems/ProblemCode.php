<?php

declare(strict_types=1);

namespace App\Http\Problems;

use Symfony\Component\HttpFoundation\Response;

/**
 * The fixed list of problems the customer API answers with (ADR 0005): each has its status, its
 * title, its `type` URI and a detail that names no internal identifier.
 */
enum ProblemCode: string
{
    case InvalidRequest = 'invalid_request';
    case Unauthenticated = 'unauthenticated';
    case NotFound = 'not_found';
    case MethodNotAllowed = 'method_not_allowed';
    case NotAcceptable = 'not_acceptable';
    case PreconditionFailed = 'precondition_failed';
    case UnsupportedMediaType = 'unsupported_media_type';
    case ValidationFailed = 'validation_failed';
    case PreconditionRequired = 'precondition_required';
    case TooManyRequests = 'too_many_requests';
    case InternalError = 'internal_error';

    /**
     * The problem of an HTTP status; a status outside the list is an internal error.
     */
    public static function forStatus(int $status): self
    {
        foreach (self::cases() as $code) {
            if ($code->status() === $status) {
                return $code;
            }
        }

        return self::InternalError;
    }

    /**
     * The HTTP status the problem is answered with.
     */
    public function status(): int
    {
        return match ($this) {
            self::InvalidRequest => Response::HTTP_BAD_REQUEST,
            self::Unauthenticated => Response::HTTP_UNAUTHORIZED,
            self::NotFound => Response::HTTP_NOT_FOUND,
            self::MethodNotAllowed => Response::HTTP_METHOD_NOT_ALLOWED,
            self::NotAcceptable => Response::HTTP_NOT_ACCEPTABLE,
            self::PreconditionFailed => Response::HTTP_PRECONDITION_FAILED,
            self::UnsupportedMediaType => Response::HTTP_UNSUPPORTED_MEDIA_TYPE,
            self::ValidationFailed => Response::HTTP_UNPROCESSABLE_ENTITY,
            self::PreconditionRequired => Response::HTTP_PRECONDITION_REQUIRED,
            self::TooManyRequests => Response::HTTP_TOO_MANY_REQUESTS,
            self::InternalError => Response::HTTP_INTERNAL_SERVER_ERROR,
        };
    }

    /**
     * The `type` URI: the code in kebab-case under the one base, `/problems/`.
     */
    public function type(): string
    {
        return '/problems/'.str_replace('_', '-', $this->value);
    }

    /**
     * The short, human-readable summary of the problem, the same for every occurrence.
     */
    public function title(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    /**
     * What went wrong, for a client's developer; never an exception's message.
     */
    public function detail(): string
    {
        return match ($this) {
            self::InvalidRequest => 'The request cannot be read.',
            self::Unauthenticated => 'The request has no token, or its token is revoked or expired.',
            self::NotFound => 'Nothing is at this URL.',
            self::MethodNotAllowed => 'The resource does not support this method; Allow lists the ones it does.',
            self::NotAcceptable => 'The API answers only application/json and application/problem+json.',
            self::PreconditionFailed => "If-Match does not match the resource's current ETag.",
            self::UnsupportedMediaType => 'The route does not accept a body of this Content-Type.',
            self::ValidationFailed => 'One or more fields are invalid; errors lists them.',
            self::PreconditionRequired => 'The request must send If-Match.',
            self::TooManyRequests => 'The rate limit is reached; Retry-After says how many seconds to wait.',
            self::InternalError => 'Something went wrong on our side; quote the request id when reporting it.',
        };
    }
}
