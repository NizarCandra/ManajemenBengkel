<section class="ops-grid two">
    <article class="ops-card">
        <span class="kicker">{{ $job[0] }}</span>
        <h2>{{ $job[1] }}</h2>
        <p>{{ $job[2] }}</p>
        <ol class="flow">
            @foreach($job[3] as $index => $step)
                <li class="{{ $index === 0 ? 'done' : ($index === 1 ? 'current' : '') }}">{{ $step }}</li>
            @endforeach
        </ol>
    </article>

    <form method="post" action="{{ route('workflow.store') }}" class="ops-card form-card">
        @csrf
        <input type="hidden" name="action" value="{{ $job[4] }}">
        <h2>Update pekerjaan</h2>
        <label>Status
            <select name="note">
                @foreach($job[3] as $step)
                    <option>{{ $step }}</option>
                @endforeach
            </select>
        </label>

        @if($type === 'pickup')
            <label>Catatan kondisi
                <textarea name="condition_note" placeholder="Baret, KM awal, atau kondisi kendaraan"></textarea>
            </label>
        @elseif($type === 'delivery')
            <label>KM akhir<input name="final_km" type="text" inputmode="numeric" pattern="[0-9]*" placeholder="Contoh: 24530"></label>
        @else
            <label>Estimasi waktu antar<input name="delivery_time" type="time"></label>
        @endif

        <button class="ops-primary" type="submit">Simpan status</button>
    </form>
</section>
