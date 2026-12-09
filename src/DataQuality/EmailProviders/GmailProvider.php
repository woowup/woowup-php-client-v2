<?php

namespace WoowUpV2\DataQuality\EmailProviders;

use WoowUpV2\DataQuality\Validators\LengthValidator;

class GmailProvider implements EmailProvider
{
    const DOMAIN = '@gmail.com';

    public function canonicalDomain(string $emailDomain): ?string
    {
        return $emailDomain === self::DOMAIN ? self::DOMAIN : null;
    }

    public function validators(): array
    {
        return array_merge([new LengthValidator(6, 30)], EmailUserValidators::common());
    }
}
