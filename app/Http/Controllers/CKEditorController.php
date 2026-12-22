<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CKEditorController extends Controller
{
    public function upload(Request $request)
    {
        $request->validate([
            'upload' => ['required', 'image', 'mimes:jpeg,png,gif,webp', 'max:204800'],
        ]);

        $file = $request->file('upload');
        // расширение берём из реального MIME-типа, а не от клиента
        $fileName = Str::random(40) . '.' . $file->guessExtension();
        $file->move(public_path('images'), $fileName);

        $CKEditorFuncNum = (int) $request->input('CKEditorFuncNum');
        $url = asset('images/' . $fileName);
        $msg = 'Image successfully uploaded';

        $response = '<script>window.parent.CKEDITOR.tools.callFunction('
            . $CKEditorFuncNum . ', '
            . json_encode($url) . ', '
            . json_encode($msg)
            . ')</script>';

        return response($response, 200)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }
}
