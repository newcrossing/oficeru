<?php

namespace App\Http\Controllers;

use App\Helpers\Activity;
use App\Mail\ContactMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class ContactController extends Controller
{
    public function index()
    {
        return view('frontend.contact.index');
    }

    public function ok()
    {
        return view('frontend.contact.ok');
    }

    public function send(Request $request)
    {
       // Log::notice('Отправка сообщения через контакт', $request->all());
        $request->validate([
            'name' => 'required|string|min:3|max:255',
            'email' => 'required|email|max:255',
            'text' => 'required|string|max:5000',
            'captcha' => 'required|captcha',
        ], [
            'name.required' => 'Название должно быть заполнено!',
            'name.min' => 'Минимальная длина поля 3 символа!',
            'captcha.required' => 'Капчу надо заполнить!',
            'captcha.captcha' => 'Неверно введена капча. Робот?',
        ]);

        $data = [
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'text' => $request->input('text'),
        ];

        Mail::to(config('mail.contact_address'))->queue(new ContactMail($data));

        // email попадает в HTML-журнал админки, поэтому экранируем
        Activity::add('Отправлено сообщение через Контакт от ' . e($data['email']));

        return redirect()->route('contact.ok')->with('success', 'Сохранено.');
    }
}
