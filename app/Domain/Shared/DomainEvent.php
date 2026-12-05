<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Something that happened in the domain and that other parts of the platform may react to (a
 * marker: each event is an immutable value with what happened and when).
 */
interface DomainEvent {}
