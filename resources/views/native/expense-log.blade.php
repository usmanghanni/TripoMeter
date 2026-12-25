@php
    $ui = \App\Support\UiStyle::current();
@endphp
@use('App\Support\LocalTime')
@use('App\Icons\Ios')
@use('App\Icons\Android')

{{-- The cards scroll with the expenses: together they can fill a small screen. --}}
<column fill class="{{ $ui->screen() }}">
    <list class="w-full" transparent>
        <column class="w-full gap-3 px-4 pt-4">
            @include('native.partials.vehicle-switcher', ['vehicles' => $this->vehicles, 'currentVehicle' => $this->currentVehicle])

            @if ($this->oilChange)
                <column class="{{ $this->oilChange['is_due_soon'] ? $ui->notice() : $ui->card() }} gap-2">
                    <row class="w-full items-center justify-between">
                        <text class="text-xs text-theme-on-surface-variant">Next oil change</text>
                        @if ($this->oilChange['is_overdue'])
                            <text class="text-xs font-bold text-theme-destructive">Overdue</text>
                        @elseif ($this->oilChange['is_due_soon'])
                            <text class="text-xs font-bold text-theme-accent">Due soon</text>
                        @endif
                    </row>
                    <text class="text-lg font-bold text-theme-on-surface">{{ \App\Support\OilChange::summary($this->oilChange) }}</text>
                    <progress-bar :value="$this->oilChange['fraction_left']" a11y-label="Oil life about {{ round($this->oilChange['fraction_left'] * 100) }} percent" />
                    <text class="text-xs text-theme-on-surface-variant">Last changed {{ $this->oilChange['last_on']->format('j M Y') }}{{ $this->oilChange['last_km'] ? ' at '.number_format($this->oilChange['last_km']).' km' : '' }}{{ $this->oilChange['due_km'] ? ' · next at '.number_format($this->oilChange['due_km']).' km' : '' }}{{ $this->odometer ? ' · odometer now ~'.number_format($this->odometer['km']).' km' : '' }}</text>
                    <button variant="ghost" @press="addOilChange" class="w-full">Log oil change</button>
                </column>
            @else
                <column class="{{ $ui->card() }} gap-2">
                    <text class="text-sm font-bold text-theme-on-surface">Track oil changes</text>
                    <text class="text-xs text-theme-on-surface-variant">Log your last oil change with the odometer reading to see how far until the next one.</text>
                    <button variant="ghost" @press="addOilChange" class="w-full">Log oil change</button>
                </column>
            @endif

            @if ($this->yearTotals !== [])
                <column class="{{ $ui->card() }} gap-1">
                    <row class="w-full items-center justify-between">
                        <text class="text-xs text-theme-on-surface-variant">Spent in {{ LocalTime::today()->year }}</text>
                        <text class="text-lg font-bold text-theme-on-surface">{{ number_format(array_sum($this->yearTotals), 2) }}</text>
                    </row>
                    @foreach ($this->yearTotals as $category => $total)
                        <row class="w-full justify-between">
                            <text class="text-sm text-theme-on-surface-variant">{{ \App\Models\Expense::CATEGORIES[$category] ?? 'Other' }}</text>
                            <text class="text-sm text-theme-on-surface">{{ number_format($total, 2) }}</text>
                        </row>
                    @endforeach
                </column>
            @endif

            <button variant="primary" size="lg" :ios-icon="Ios::Plus" :android-icon="Android::Add" @press="addExpense" class="w-full">Add expense</button>
        </column>

        @if ($this->expenses->isEmpty())
            @include('native.partials.empty', ['ios' => Ios::WrenchAndScrewdriver, 'android' => Android::Build, 'title' => 'No expenses yet', 'detail' => 'Add services, oil changes, tyres, insurance and more.'])
        @endif

        @foreach ($this->expensesByMonth as $month => $expenses)
            <list-section :key="$month" header="{{ $month }}">
                @foreach ($expenses as $expense)
                    <list-item
                        :key="$expense->id"
                        :leadingIconIos="\App\Models\Expense::icon($expense->category)['ios']"
                        :leadingIconAndroid="\App\Models\Expense::icon($expense->category)['android']"
                        leadingIconColor="{{ $accent }}"
                        headline="{{ $expense->title ?: $expense->category_label }}"
                        supporting="{{ $expense->title ? $expense->category_label.' · ' : '' }}{{ $expense->spent_on->format('D j M') }}{{ $expense->odometer_km ? ' · '.number_format($expense->odometer_km).' km' : '' }}"
                        trailingText="{{ number_format($expense->amount, 2) }}"
                        on-swipe-delete="deleteExpense({{ $expense->id }})"
                        @press="openExpense({{ $expense->id }})"
                        a11y-hint="Opens to edit. Swipe left to delete"
                    />
                @endforeach
            </list-section>
        @endforeach
        <column class="h-6 w-full" />
    </list>
</column>
