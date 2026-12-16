<?php

declare(strict_types=1);

namespace App\Http\Controllers\BackOffice;

use App\Application\Tenancy\ActingStaff;
use App\Application\Wallet\CreditCashback;
use App\Domain\Shared\DomainError;
use App\Domain\Wallet\LedgerEntry;
use App\Http\Requests\BackOffice\PurchaseRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The counter of the company in the URL, where any staff member records a customer's purchase and
 * credits its cashback; it answers only while the company has cashback on (`module:cashback`).
 */
final readonly class PurchaseController
{
    /**
     * Cents in one unit of the currency.
     */
    private const int CENTS_PER_UNIT = 100;

    /**
     * Takes the use case, and the connection whose transaction keeps the entry and the standing it
     * moved together, and holds the wallet's row lock until both are written.
     */
    public function __construct(
        private CreditCashback $credit,
        private ConnectionInterface $connection,
    ) {}

    /**
     * Shows the purchase form.
     */
    public function create(ActingStaff $acting): View
    {
        return view('back-office.purchases', ['acting' => $acting]);
    }

    /**
     * Records the purchase and credits its cashback; the same purchase sent again is accepted and
     * credits nothing more.
     *
     * @throws AccessDeniedHttpException when the company is suspended or has cashback off.
     * @throws ValidationException when a value is refused, the customer is unknown or does not follow
     *                             the company, or the reference names another purchase.
     */
    public function store(PurchaseRequest $request, ActingStaff $acting): RedirectResponse
    {
        try {
            $entry = $this->connection->transaction(
                fn (): LedgerEntry => $this->credit->handle($acting, $request->toInput()),
            );
        } catch (DomainError $refused) {
            throw PurchaseRefusal::toHttp($refused);
        }

        $cents = $entry->entry->amount->cents;
        $cashback = sprintf('%d.%02d', intdiv($cents, self::CENTS_PER_UNIT), $cents % self::CENTS_PER_UNIT);

        return redirect()->route('back-office.purchases', $acting->company->id->value, Response::HTTP_SEE_OTHER)
            ->with('status', __('back-office.status.purchase', ['cashback' => $cashback]));
    }
}
