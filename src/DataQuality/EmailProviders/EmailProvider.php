<?php

namespace WoowUpV2\DataQuality\EmailProviders;

use WoowUpV2\DataQuality\Tld\TldCorrector;
use WoowUpV2\DataQuality\Validators\ValidatorInterface;

interface EmailProvider
{
    /**
     * The provider's canonical "@domain" for an "@domain" it owns, typos fixed; null when it isn't its domain.
     */
    public function canonicalDomain(string $emailDomain): ?string;

    /**
     * Whether the domain names this provider together with another one ("hotmail.yahoo.com").
     */
    public function hasMixedDomains(string $domainPart): bool;

    /**
     * The domain with the provider's typos fixed in its name only, so the TldCorrector recognizes the provider.
     */
    public function withBrandFixed(string $emailDomain): string;

    /**
     * Last pass over a canonical domain once its user is valid: null when its suffix can't be recovered.
     */
    public function finalizeDomain(string $domain, ?TldCorrector $tldCorrector): ?string;

    /**
     * @return ValidatorInterface[] run against the cleaned user (the part before "@")
     */
    public function validators(): array;
}
