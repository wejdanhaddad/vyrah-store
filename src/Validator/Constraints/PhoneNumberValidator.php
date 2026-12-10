<?php
namespace App\Validator\Constraints;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates a Tunisian phone number.
 */
class PhoneNumberValidator extends ConstraintValidator
{
    public function validate($value, Constraint $constraint)
    {
        if (null === $value) {
            return;
        }

        $normalizedValue = preg_replace('/[\\s().-]/', '', $value);

        if (!is_string($normalizedValue) || !preg_match('/^(?:\\+216)?[0-9]{8}$/D', $normalizedValue)) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ string }}', $value)
                ->addViolation();
        }
    }
}
