@php
    $isActive = old('form_id') === $idPrefix;
    $formErrors = $isActive ? $errors : new \Illuminate\Support\MessageBag();
    $selectedType = $isActive ? old('type') : $record?->type;
@endphp

<input type="hidden" name="form_id" value="{{ $idPrefix }}">

<div class="row g-2">
    <div class="col-md-6">
        <label for="{{ $idPrefix }}-vehicle_id" class="form-label">Vehicle</label>
        <select id="{{ $idPrefix }}-vehicle_id" name="vehicle_id" class="form-select @if ($formErrors->has('vehicle_id')) is-invalid @endif" required>
            <option value="">Select vehicle</option>
            @foreach ($vehicles as $vehicle)
                <option value="{{ $vehicle->id }}" {{ (string) ($isActive ? old('vehicle_id') : $record?->vehicle_id) === (string) $vehicle->id ? 'selected' : '' }}>{{ $vehicle->model }}</option>
            @endforeach
        </select>
        @if ($formErrors->has('vehicle_id'))
            <div class="invalid-feedback">{{ $formErrors->first('vehicle_id') }}</div>
        @endif
    </div>
    <div class="col-md-6">
        <label for="{{ $idPrefix }}-driver_id" class="form-label">Driver</label>
        <select id="{{ $idPrefix }}-driver_id" name="driver_id" class="form-select @if ($formErrors->has('driver_id')) is-invalid @endif" required>
            <option value="">Select driver</option>
            @foreach ($drivers as $driver)
                <option value="{{ $driver->id }}" {{ (string) ($isActive ? old('driver_id') : $record?->driver_id) === (string) $driver->id ? 'selected' : '' }}>{{ $driver->name }}</option>
            @endforeach
        </select>
        @if ($formErrors->has('driver_id'))
            <div class="invalid-feedback">{{ $formErrors->first('driver_id') }}</div>
        @endif
    </div>
    <div class="col-md-6">
        <label for="{{ $idPrefix }}-type" class="form-label">Type</label>
        <select id="{{ $idPrefix }}-type" data-repair-type-select name="type" class="form-select @if ($formErrors->has('type')) is-invalid @endif" required>
            <option value="">Select type</option>
            @foreach ($types as $key => $label)
                <option value="{{ $key }}" {{ $selectedType === $key ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        @if ($formErrors->has('type'))
            <div class="invalid-feedback">{{ $formErrors->first('type') }}</div>
        @endif
    </div>
    <div class="col-md-6" data-repair-mileage-field>
        <label for="{{ $idPrefix }}-mileage" class="form-label">Mileage (km)</label>
        <input id="{{ $idPrefix }}-mileage" type="number" min="0" name="mileage" value="{{ $isActive ? old('mileage') : $record?->mileage }}" class="form-control @if ($formErrors->has('mileage')) is-invalid @endif" placeholder="Vehicle Service or Repair only">
        @if ($formErrors->has('mileage'))
            <div class="invalid-feedback">{{ $formErrors->first('mileage') }}</div>
        @endif
    </div>
    <div class="col-md-6">
        <label for="{{ $idPrefix }}-cost" class="form-label">Cost</label>
        <input id="{{ $idPrefix }}-cost" type="number" min="0" step="0.01" name="cost" value="{{ $isActive ? old('cost') : $record?->cost }}" class="form-control @if ($formErrors->has('cost')) is-invalid @endif" placeholder="e.g. 5000.00" required>
        @if ($formErrors->has('cost'))
            <div class="invalid-feedback">{{ $formErrors->first('cost') }}</div>
        @endif
    </div>
    <div class="col-md-6">
        <label for="{{ $idPrefix }}-date" class="form-label">Date</label>
        <input id="{{ $idPrefix }}-date" type="date" name="date" value="{{ $isActive ? old('date') : ($record?->recorded_at?->format('Y-m-d') ?? now()->format('Y-m-d')) }}" class="form-control @if ($formErrors->has('date')) is-invalid @endif" required>
        @if ($formErrors->has('date'))
            <div class="invalid-feedback">{{ $formErrors->first('date') }}</div>
        @else
            <div class="form-text">Counts toward this date's month.</div>
        @endif
    </div>
    <div class="col-md-6">
        <label for="{{ $idPrefix }}-bill" class="form-label">Bill / Receipt Photo</label>
        <input id="{{ $idPrefix }}-bill" type="file" name="bill" accept="image/*" class="form-control @if ($formErrors->has('bill')) is-invalid @endif" @if (! $record) required @endif>
        @if ($formErrors->has('bill'))
            <div class="invalid-feedback">{{ $formErrors->first('bill') }}</div>
        @elseif ($record)
            <div class="form-text">Leave blank to keep the current bill photo.</div>
        @endif
    </div>
    <div class="col-12">
        <label for="{{ $idPrefix }}-description" class="form-label">Description</label>
        <textarea id="{{ $idPrefix }}-description" name="description" rows="2" class="form-control @if ($formErrors->has('description')) is-invalid @endif" placeholder="Optional details...">{{ $isActive ? old('description') : $record?->description }}</textarea>
        @if ($formErrors->has('description'))
            <div class="invalid-feedback">{{ $formErrors->first('description') }}</div>
        @endif
    </div>
</div>
