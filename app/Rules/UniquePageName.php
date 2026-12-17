<?php

namespace App\Rules;

use App\Models\Page;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A page name is lowercased and hyphenated before it is stored, so the stored
 * form is what has to be unique -- not what was typed. Validating the raw input
 * let 'My_Page' past while 'my-page' already existed, and the write then hit the
 * pages_name_unique index instead of coming back as a validation error.
 *
 * Renaming a page also has to leave its own row out of the check, or a page
 * could never be saved under the name it already has.
 */
class UniquePageName implements ValidationRule
{
    public function __construct(protected ?Page $ignoring = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $stored = Page::normalizeName($value);

        $query = Page::where('name', $stored);

        if ($this->ignoring !== null) {
            $query->whereKeyNot($this->ignoring->getKey());
        }

        if (! $query->exists()) {
            return;
        }

        // Say what the name becomes when it is not what they typed, since the
        // clash is otherwise invisible to them.
        $fail($stored === $value
            ? 'The name ":input" is already taken. Please choose a different one.'
            : sprintf('The name ":input" is saved as "%s", which is already taken. Please choose a different one.', $stored));
    }
}
