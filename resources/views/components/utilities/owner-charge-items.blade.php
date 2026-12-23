@props(['items'])
@foreach($items as $item)
    <span class="block whitespace-nowrap">{{ $item['name'] }} <span class="font-semibold">{{ \App\Support\Money::rm($item['amount']) }}</span></span>
@endforeach
