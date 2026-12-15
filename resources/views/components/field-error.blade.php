@props(['name', 'bag' => 'default', 'id' => null])
@php($bagErrors = $errors->getBag($bag))
@if ($bagErrors->has($name))
    <p id="{{ $id ?? $bag.'-'.$name.'-error' }}" {{ $attributes->merge(['class' => 'field-error']) }}>{{ $bagErrors->first($name) }}</p>
@endif
