<?php

declare(strict_types=1);

namespace Tests\Support\Customer;

use App\Application\Customer\CustomerSession;
use App\Application\Customer\DeleteAccount;
use App\Application\Customer\FollowCompanies;
use App\Application\Customer\ManageProfile;
use App\Application\Customer\RequestCode;
use App\Application\Customer\VerifyCode;
use App\Domain\Customer\CodeDeliveryThrottled;
use App\Domain\Customer\CodeDeliveryUnavailable;
use App\Domain\Customer\CodeRefused;
use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Customer\TooManyCodes;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Shared\InvalidName;
use App\Domain\Tenancy\ModuleNotInPlan;
use App\Infrastructure\Customer\HmacOneTimeCodes;
use Tests\Support\Tenancy\TenancyKit;

/**
 * The customer use cases over in-memory ports, the two companies of {@see TenancyKit} and a clock
 * that stands still.
 */
final readonly class CustomerKit
{
    /**
     * The in-memory accounts the use cases sign in and change.
     */
    public InMemoryCustomerRepository $customers;

    /**
     * The in-memory store of the codes sent.
     */
    public InMemoryCodeChallenges $challenges;

    /**
     * The in-memory record of who follows which company.
     */
    public InMemoryFollowing $following;

    /**
     * The in-memory sessions, one token per device.
     */
    public InMemoryAccessTokens $tokens;

    /**
     * The recorder of the codes as the phones receive them.
     */
    public RecordingOtpSender $sender;

    /**
     * The clock every use case reads, which stands still until the test moves it.
     */
    public FixedClock $clock;

    /**
     * The kit of companies and their staff.
     */
    public TenancyKit $tenancy;

    /**
     * Starts with no customer.
     *
     * @throws InvalidIdentifier when a fixed id of the tenancy kit is refused, which none is.
     * @throws InvalidName when a fixed name of the tenancy kit is refused, which none is.
     * @throws ModuleNotInPlan when a plan of the tenancy kit lacks a module, which none is given.
     */
    public function __construct()
    {
        $this->customers = new InMemoryCustomerRepository;
        $this->challenges = new InMemoryCodeChallenges;
        $this->following = new InMemoryFollowing;
        $this->tokens = new InMemoryAccessTokens;
        $this->sender = new RecordingOtpSender;
        $this->clock = new FixedClock;
        $this->tenancy = new TenancyKit;
    }

    /**
     * Builds the use case that sends codes.
     */
    public function requestCode(): RequestCode
    {
        return new RequestCode($this->challenges, new HmacOneTimeCodes('test key'), $this->sender, $this->clock);
    }

    /**
     * Builds the use case that checks codes.
     */
    public function verifyCode(): VerifyCode
    {
        return new VerifyCode($this->challenges, new HmacOneTimeCodes('test key'), $this->customers, $this->clock);
    }

    /**
     * Builds the use case that opens and closes sessions.
     */
    public function session(): CustomerSession
    {
        return new CustomerSession($this->verifyCode(), $this->tokens);
    }

    /**
     * Builds the use case that reads and changes profiles.
     */
    public function profile(): ManageProfile
    {
        return new ManageProfile($this->customers, $this->clock);
    }

    /**
     * Builds the use case that deletes accounts.
     */
    public function deleteAccount(): DeleteAccount
    {
        return new DeleteAccount($this->customers, $this->following, $this->tokens, $this->clock);
    }

    /**
     * Builds the use case that follows companies.
     */
    public function followCompanies(): FollowCompanies
    {
        return new FollowCompanies($this->following, $this->tenancy->companies, $this->clock);
    }

    /**
     * Signs the phone up with the code it receives, and returns its token.
     *
     * @throws InvalidCustomerData when the phone is refused.
     * @throws TooManyCodes when the phone asked for too many codes.
     * @throws CodeDeliveryThrottled when the sender refuses more codes, which the recording one never does.
     * @throws CodeDeliveryUnavailable when the sender fails, which the recording one never does.
     * @throws CodeRefused when the code it received is refused.
     */
    public function signUp(string $phone): string
    {
        $this->requestCode()->handle($phone);

        return $this->session()->open($phone, $this->sender->codeFor($phone), 'Test phone');
    }
}
