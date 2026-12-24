@component('mail::layout')
@slot('header')
@component('mail::header', ['url' => 'https://fizo2023.oficeru.ru'])
Физо.Офицеру.ру
@endcomponent
@endslot

# Результаты по физической подготовке

Дата сдачи: **{{ $data['date'] }}**

@component('mail::table')
| Упражнение | Результат | Балл |
|:------------|:---------:|-----:|
@foreach($data['exercises'] as $exercise)
| {{ str_replace('|', '\|', $exercise['name']) }} | {{ $exercise['result'] !== '' ? str_replace('|', '\|', $exercise['result']) : '—' }} | {{ $exercise['score'] !== '' ? $exercise['score'] : '—' }} |
@endforeach
| **Общий балл** | | **{{ $data['bl'] !== '' ? $data['bl'] : '—' }}** |
@endcomponent

<div style="font-size:20px;font-weight:bold;line-height:28px;color:#3d4852;margin-top:20px;">
Оценка: {{ $data['oc'] !== '' ? $data['oc'] : '—' }}
</div>

<div style="font-size:20px;font-weight:bold;line-height:28px;color:#3d4852;margin-top:8px;">
Уровень: {{ $data['lv'] !== '' ? $data['lv'] : '—' }}
</div>

@slot('footer')
@component('mail::footer')
© {{ date('Y') }} Физо.Офицеру.ру. Все права защищены.
@endcomponent
@endslot
@endcomponent
