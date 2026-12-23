@props(['report', 'group' => null, 'withGroup' => false])
<form method="GET" class="period period-form" data-period-form>
    <x-admin.icon name="calendar" :size="18" />
    <label class="sr-only" for="period">Période</label>
    <select id="period" name="period" data-period-select>
        @foreach (\App\Support\SalesReport::PERIODS as $key => $label)
            <option value="{{ $key }}" @selected($report->period === $key)>{{ $label }}</option>
        @endforeach
    </select>
    <span class="period-dates" data-period-dates @if ($report->period !== 'custom') hidden @endif>
        <label class="sr-only" for="period-from">Du</label>
        <input type="date" id="period-from" name="from" value="{{ $report->from->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" @disabled($report->period !== 'custom')>
        <span aria-hidden="true">→</span>
        <label class="sr-only" for="period-to">Au</label>
        <input type="date" id="period-to" name="to" value="{{ $report->to->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" @disabled($report->period !== 'custom')>
        <button class="btn btn-sm btn-primary">Appliquer</button>
    </span>
    @if ($withGroup)
        <label class="sr-only" for="group">Regroupement</label>
        <select id="group" name="group" data-autosubmit>
            @foreach (['day' => 'Par jour', 'week' => 'Par semaine', 'month' => 'Par mois'] as $key => $label)
                <option value="{{ $key }}" @selected($group === $key)>{{ $label }}</option>
            @endforeach
        </select>
    @endif
</form>
<script @nonce>
(() => {
    const form = document.currentScript.previousElementSibling;
    const select = form.querySelector('[data-period-select]');
    const dates = form.querySelector('[data-period-dates]');
    select.addEventListener('change', () => {
        const custom = select.value === 'custom';
        dates.hidden = !custom;
        dates.querySelectorAll('input').forEach(input => { input.disabled = !custom; });
        if (!custom) { form.requestSubmit(); }
    });
})();
</script>
