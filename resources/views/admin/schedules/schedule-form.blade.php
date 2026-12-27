{{-- Форма проведения занятия в расписании: занятие, зал, время, вместимость
     и стоимость. Одна и та же для добавления и для правки. --}}
@extends('layouts.app')

@php
    $isNew = ! $schedule->exists;
    $startValue = old('start_time', $schedule->start_time?->format('Y-m-d\TH:i'));
    $endValue = old('end_time', $schedule->end_time?->format('Y-m-d\TH:i'));
@endphp

@section('title', $isNew ? 'Новое проведение' : 'Правка проведения')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-7">
            <div class="card">
                <div class="card-body">
                    <h1 class="h4 mb-3">
                        {{ $isNew ? 'Поставить занятие в расписание' : 'Правка проведения' }}
                    </h1>

                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST"
                          action="{{ $isNew ? route('admin.schedules.store') : route('admin.schedules.update', $schedule) }}">
                        @csrf
                        @unless ($isNew)
                            @method('PUT')
                        @endunless

                        <div class="mb-3">
                            <label for="lesson_id" class="form-label">Занятие</label>
                            <select class="form-select @error('lesson_id') is-invalid @enderror"
                                    id="lesson_id" name="lesson_id" required>
                                <option value="">— выберите занятие —</option>
                                @foreach ($lessons as $item)
                                    <option value="{{ $item->id }}"
                                        @selected((int) old('lesson_id', $schedule->lesson_id) === $item->id)>
                                        {{ $item->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="room_id" class="form-label">Зал</label>
                            <select class="form-select @error('room_id') is-invalid @enderror"
                                    id="room_id" name="room_id" required>
                                <option value="">— выберите зал —</option>
                                @foreach ($rooms as $room)
                                    <option value="{{ $room->id }}"
                                        @selected((int) old('room_id', $schedule->room_id) === $room->id)>
                                        {{ $room->label() }}
                                    </option>
                                @endforeach
                            </select>
                            <div class="form-text">
                                Занятость зала проверяется при сохранении: два занятия
                                в одно время в одном зале поставить нельзя.
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-sm-6 mb-3">
                                <label for="start_time" class="form-label">Начало</label>
                                <input type="datetime-local"
                                       class="form-control @error('start_time') is-invalid @enderror"
                                       id="start_time" name="start_time" value="{{ $startValue }}" required>
                            </div>

                            <div class="col-sm-6 mb-3">
                                <label for="end_time" class="form-label">Окончание</label>
                                <input type="datetime-local"
                                       class="form-control @error('end_time') is-invalid @enderror"
                                       id="end_time" name="end_time" value="{{ $endValue }}" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-sm-6 mb-3">
                                <label for="max_students" class="form-label">Количество человек</label>
                                <input type="number" min="1" step="1"
                                       class="form-control @error('max_students') is-invalid @enderror"
                                       id="max_students" name="max_students"
                                       value="{{ old('max_students', $schedule->max_students) }}" required>
                                <div class="form-text">Не больше вместимости выбранного зала.</div>
                            </div>

                            <div class="col-sm-6 mb-4">
                                <label for="price" class="form-label">Стоимость, ₽</label>
                                <input type="number" min="0" step="1"
                                       class="form-control @error('price') is-invalid @enderror"
                                       id="price" name="price"
                                       value="{{ old('price', $schedule->price ? (int) $schedule->price : config('studio.default_price')) }}"
                                       required>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            {{ $isNew ? 'Поставить в расписание' : 'Сохранить' }}
                        </button>
                        <a href="{{ route('dashboard') }}" class="btn btn-link">Отмена</a>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
