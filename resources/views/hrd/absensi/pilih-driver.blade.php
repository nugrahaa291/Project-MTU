@php $pilihDriver = request()->hasAny(['unit_id', 'karyawan_id']); @endphp
<div data-pilih-driver>
    <span class="label">Unit / Karyawan</span>
    <select name="unit_id" aria-label="Pilih unit" class="input" @if($pilihDriver) hidden @endif>
        <option value="" disabled @selected(!$pilihDriver)>Pilih unit</option>
        <option value="" @selected($pilihDriver && !request('unit_id'))>Semua unit</option>
        @foreach ($karyawan->pluck('jabatan')->filter()->unique('id')->sortBy('nama') as $unit)
            <option value="{{ $unit->id }}" @selected(request('unit_id') == $unit->id)>{{ $unit->nama }}</option>
        @endforeach
    </select>
    <div data-daftar-driver @if(!$pilihDriver) hidden @endif>
        <div class="flex gap-1">
            <button type="button" class="btn btn-outline" aria-label="Kembali ke pilihan unit" title="Pilih unit lain">←</button>
            <select name="karyawan_id" aria-label="Pilih karyawan" class="input">
                <option value="">Semua karyawan</option>
                @foreach ($karyawan as $k)
                    <option data-unit="{{ $k->jabatan_id }}" value="{{ $k->id }}" @selected(request('karyawan_id') == $k->id)>{{ $k->nama }}</option>
                @endforeach
            </select>
        </div>
    </div>
</div>
<script>
(() => {
    const picker = document.currentScript.previousElementSibling;
    const [unit, driver] = picker.querySelectorAll('select');
    const list = picker.querySelector('[data-daftar-driver]');
    function filterDrivers() {
        for (const option of driver.options) {
            option.hidden = !!(option.value && unit.value && option.dataset.unit !== unit.value);
            option.disabled = option.hidden;
        }
    }
    filterDrivers();
    unit.addEventListener('change', () => {
        driver.value = '';
        filterDrivers();
        unit.hidden = true;
        list.hidden = false;
        driver.focus();
    });
    picker.querySelector('button').addEventListener('click', () => {
        list.hidden = true;
        unit.hidden = false;
        driver.value = '';
        unit.selectedIndex = 0;
        unit.focus();
        driver.dispatchEvent(new Event('change', { bubbles: true }));
    });
})();
</script>
