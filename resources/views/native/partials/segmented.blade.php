{{--
    A row of choices, one selected.
    @param array<string, string> $options  value => label
    @param string $selected
    @param string $action                  method called with the value
    @param string $a11y                    what is being chosen
--}}
<row class="w-full gap-2">
    @foreach ($options as $value => $label)
        <button
            variant="{{ $selected === $value ? 'primary' : 'ghost' }}"
            @press="{{ $action }}('{{ $value }}')"
            a11y-label="{{ $a11y }} {{ $label }}{{ $selected === $value ? ', selected' : '' }}"
            class="flex-1"
        >{{ $label }}</button>
    @endforeach
</row>
