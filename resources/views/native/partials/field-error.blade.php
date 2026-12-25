{{--
    The validation message under a field, if any.
    @param array<string, string> $fieldErrors
    @param string $field
--}}
@isset($fieldErrors[$field])
    <text class="text-xs text-theme-destructive">{{ $fieldErrors[$field] }}</text>
@endisset
