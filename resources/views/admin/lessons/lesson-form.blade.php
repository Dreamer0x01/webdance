{{-- Форма занятия: одна и та же для создания и для правки, режим определяется
     тем, сохранена ли модель. --}}
@extends('layouts.app')

@php
    $isNew = ! $lesson->exists;
@endphp

@section('title', $isNew ? 'Новое занятие' : 'Правка занятия')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-7">
            <div class="card">
                <div class="card-body">
                    <h1 class="h4 mb-3">{{ $isNew ? 'Новое занятие' : 'Правка занятия' }}</h1>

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
                          action="{{ $isNew ? route('admin.lessons.store') : route('admin.lessons.update', $lesson) }}">
                        @csrf
                        @unless ($isNew)
                            @method('PUT')
                        @endunless

                        <div class="mb-3">
                            <label for="name" class="form-label">Название</label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror"
                                   id="name" name="name" value="{{ old('name', $lesson->name) }}"
                                   placeholder="Например: Хип-хоп" required>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Описание</label>
                            <textarea class="form-control @error('description') is-invalid @enderror"
                                      id="description" name="description" rows="4"
                                      required>{{ old('description', $lesson->description) }}</textarea>
                            <div class="form-text">Это описание посетители видят в расписании.</div>
                        </div>

                        <div class="mb-4">
                            <label for="status" class="form-label">Статус</label>
                            <select class="form-select @error('status') is-invalid @enderror"
                                    id="status" name="status" required>
                                @foreach ($statuses as $status)
                                    <option value="{{ $status->value }}"
                                        @selected(old('status', $lesson->status?->value) === $status->value)>
                                        @switch($status)
                                            @case(\App\Enums\LessonStatuses::published)
                                                Опубликовано — видно всем и доступно для записи
                                                @break
                                            @case(\App\Enums\LessonStatuses::hide_from_users)
                                                Скрыто от посетителей — видно только администраторам
                                                @break
                                            @default
                                                Скрыто ото всех
                                        @endswitch
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            {{ $isNew ? 'Создать' : 'Сохранить' }}
                        </button>
                        <a href="{{ route('dashboard') }}" class="btn btn-link">Отмена</a>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
