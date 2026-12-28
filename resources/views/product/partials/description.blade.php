{{--
View contract:
- Expects: $descriptionSections from App\Modules\Catalog\Support\ProductDescription::sections().
--}}
<div class="product-description">
    @foreach($descriptionSections as $section)
        <div class="product-description-section">
            @if($section['title'] !== null)
                <h3>{{ $section['title'] }}</h3>
            @endif
            @foreach($section['blocks'] as $block)
                @if($block['type'] === 'specs')
                    <dl>
                        @foreach($block['rows'] as [$name, $value])
                            <div><dt>{{ $name }}</dt><dd>{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                @elseif($block['type'] === 'list')
                    <ul>
                        @foreach($block['items'] as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                @else
                    <p>{{ $block['text'] }}</p>
                @endif
            @endforeach
        </div>
    @endforeach
</div>
