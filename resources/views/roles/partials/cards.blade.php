@if(! empty($hero))
    <section class="ops-hero {{ ! empty($heroCompact) ? 'compact' : '' }}">
        <div>
            <span>{{ $hero['kicker'] }}</span>
            <h2>{{ $hero['title'] }}</h2>
            @if(! empty($hero['description']))
                <p>{{ $hero['description'] }}</p>
            @endif
        </div>

        @if(! empty($hero['link']))
            <a class="ops-primary" href="{{ $hero['link'] }}">{{ $hero['action'] }}</a>
        @elseif(! empty($hero['dialog']))
            <button class="ops-primary" type="button" data-dialog="{{ $hero['dialog'] }}">{{ $hero['action'] }}</button>
        @endif
    </section>
@endif

@if(! empty($metrics))
    <section class="ops-metrics">
        @foreach($metrics as $metric)
            <article>
                <small>{{ $metric[0] }}</small>
                <strong>{{ $metric[1] }}</strong>
                <em>{{ $metric[2] }}</em>
            </article>
        @endforeach
    </section>
@endif

@if(! empty($cards))
    <section class="ops-grid {{ count($cards) > 2 ? 'three' : 'two' }}">
        @foreach($cards as $card)
            <article class="ops-card">
                <span class="kicker">{{ $card['kicker'] }}</span>
                <h2>{{ $card['title'] }}</h2>

                @if(! empty($card['link']))
                    <a href="{{ $card['link'] }}">{{ $card['action'] }}</a>
                @elseif(! empty($card['dialog']))
                    <button type="button" data-dialog="{{ $card['dialog'] }}">{{ $card['action'] }}</button>
                @elseif(! empty($card['action']))
                    <button type="button" data-action="{{ $card['action'] }}">{{ $card['action'] }}</button>
                @endif
            </article>
        @endforeach
    </section>
@endif
