@component('mail::message')
# Результаты по физической подготовке

Дата сдачи: **{{ $data['date'] }}**

@component('mail::table')
| Упражнение | Результат | Балл |
|:------------|:---------:|-----:|
@foreach($data['exercises'] as $exercise)
| {{ str_replace('|', '\|', $exercise['name']) }} | {{ $exercise['result'] !== '' ? str_replace('|', '\|', $exercise['result']) : '—' }} | {{ $exercise['score'] !== '' ? $exercise['score'] : '—' }} |
@endforeach
| **Общий балл** | | **{{ $data['bl'] !== '' ? $data['bl'] : '—' }}** |
| **Оценка** | | **{{ $data['oc'] !== '' ? $data['oc'] : '—' }}** |
| **Уровень** | | **{{ $data['lv'] !== '' ? $data['lv'] : '—' }}** |
@endcomponent

@endcomponent
