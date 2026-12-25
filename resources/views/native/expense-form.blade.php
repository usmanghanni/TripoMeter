@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Models\Expense')
@use('App\Support\LocalTime')
<scroll-view fill class="{{ $ui->screen() }}">
    <column class="w-full gap-4 px-5 py-4">
        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">What was it for?</text>
            @foreach (array_chunk($categories, 3, true) as $row)
                <row class="w-full gap-2">
                    @foreach ($row as $value => $label)
                        <column
                            class="h-[76] flex-1 items-center justify-center gap-1 rounded-[14] border-2 {{ $category === $value ? 'border-theme-primary bg-theme-tint' : 'border-theme-card-border' }}"
                            @press="setCategory('{{ $value }}')"
                            a11y-label="{{ $label }}{{ $category === $value ? ', selected' : '' }}"
                        >
                            <icon :ios="Expense::icon($value)['ios']" :android="Expense::icon($value)['android']" :size="24" class="{{ $category === $value ? 'text-theme-primary' : 'text-theme-on-surface-variant' }}" />
                            <text class="text-center text-xs text-theme-on-surface">{{ $label }}</text>
                        </column>
                    @endforeach
                </row>
            @endforeach
        </column>

        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">Details</text>
            <outlined-text-input label="Amount" keyboard="decimal" native:model="amount" />
            @include('native.partials.field-error', ['field' => 'amount'])

            <date-picker mode="date" label="Date" native:model="spentOn" :max="LocalTime::today()->toDateString()" />
            @include('native.partials.field-error', ['field' => 'spent_on'])

            <outlined-text-input label="Odometer (km){{ $category === 'oil_change' ? '' : ', optional' }}" keyboard="decimal" native:model="odometer"
                placeholder="{{ $estimatedOdometer ? 'About '.number_format($estimatedOdometer, 0, '.', '') : '' }}" />
            @include('native.partials.field-error', ['field' => 'odometer_km'])

            @if ($category === 'oil_change')
                <outlined-text-input label="Next change at (km), optional" keyboard="decimal" native:model="nextDueKm"
                    placeholder="{{ $suggestedNextDueKm ? 'e.g. '.number_format($suggestedNextDueKm, 0, '.', '') : '' }}" />
                @include('native.partials.field-error', ['field' => 'next_due_km'])
                <text class="text-xs text-theme-on-surface-variant">The reading on the service sticker. Leave empty to use the vehicle's own interval.</text>
            @endif
        </column>

        <column class="{{ $ui->card() }} gap-3">
            <text class="text-base font-bold text-theme-on-surface">Notes</text>
            <outlined-text-input label="Description (optional)" native:model="title" placeholder="e.g. 10,000 km service" />
            <outlined-text-input label="Notes" native:model="notes" multiline :minLines="2" />
        </column>

        <button variant="primary" size="lg" @press="save" class="w-full">Save</button>

        @if ($expenseId)
            <button variant="destructive" @press="confirmDelete" class="w-full">Delete expense</button>
        @endif
    </column>
</scroll-view>
