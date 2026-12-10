<?php

namespace WoowUpV2\DataQuality\EmailProviders;

use WoowUpV2\DataQuality\Validators\GenericEmailValidator;
use WoowUpV2\DataQuality\Validators\RepeatedValidator;
use WoowUpV2\DataQuality\Validators\SequenceValidator;
use WoowUpV2\DataQuality\Validators\ValidatorInterface;

class EmailUserValidators
{
    /**
     * @param string[] $extraGenericTerms
     * @return ValidatorInterface[]
     */
    public static function common(array $extraGenericTerms = []): array
    {
        return [
            new RepeatedValidator(6, false),
            new SequenceValidator(7, 6, false),
            new GenericEmailValidator($extraGenericTerms),
        ];
    }
}
