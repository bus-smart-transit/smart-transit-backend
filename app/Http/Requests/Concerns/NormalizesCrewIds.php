<?php

namespace App\Http\Requests\Concerns;

/**
 * 2026-12-05 (user: an 8-day range schedule gave a server error): a schedule may be made with no crew yet. A Driver or
 * Chauffeur sent as 0 or an empty value means "not chosen yet" and becomes null, so it is never saved as a person
 * that does not exist.
 */
trait NormalizesCrewIds
{
    protected function prepareForValidation(): void
    {
        $crew = [];
        foreach (['driver_id', 'conductor_id'] as $key) {
            if ($this->has($key) && in_array($this->input($key), [0, '0', '', false], true)) {
                $crew[$key] = null;
            }
        }
        if ($crew !== []) {
            $this->merge($crew);
        }
    }
}
