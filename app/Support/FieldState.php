<?php

namespace App\Support;

use Illuminate\Support\ViewErrorBag;

/**
 * Accessibility attributes for an input that may carry a validation error.
 * Pairs with <x-field-error>, which renders the message under the same id.
 */
final class FieldState
{
    public static function attributes(ViewErrorBag $errors, string $name, string $bag = 'default'): string
    {
        if (! $errors->getBag($bag)->has($name)) {
            return '';
        }

        return 'aria-invalid="true" aria-describedby="'.e($bag.'-'.$name.'-error').'"';
    }

    /** The old input value only when this form's bag failed, so sibling forms stay empty. */
    public static function old(ViewErrorBag $errors, string $name, string $bag, mixed $default = ''): mixed
    {
        return $errors->getBag($bag)->any() ? old($name, $default) : $default;
    }
}
