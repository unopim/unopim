<?php

namespace Webkul\AiAgent\Services;

class ProductValueRollback
{
    /**
     * Reverse only changed fields, treating ordered lists as a single value.
     */
    public function restore(array $before, array $after, array $current): array
    {
        foreach (array_keys($before + $after) as $key) {
            $existed = array_key_exists($key, $before);
            $applied = array_key_exists($key, $after);
            $present = array_key_exists($key, $current);

            if ($existed === $applied && $before[$key] === $after[$key]) {
                continue;
            }

            $old = $existed ? $before[$key] : [];
            $new = $applied ? $after[$key] : [];
            $live = $present ? $current[$key] : [];

            if ($this->isMap($old) && $this->isMap($new) && $this->isMap($live) && ($old !== [] || $new !== [])) {
                $merged = $this->restore($old, $new, $live);

                if ($existed || $merged !== []) {
                    $current[$key] = $merged;
                } else {
                    unset($current[$key]);
                }

                continue;
            }

            abort_if($present !== $applied || $live !== $new, 409, trans('ai-agent::app.changesets.conflict'));

            if ($existed) {
                $current[$key] = $old;
            } else {
                unset($current[$key]);
            }
        }

        return $current;
    }

    /**
     * Distinguish nested attribute scopes from ordered values.
     */
    private function isMap(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }
}
