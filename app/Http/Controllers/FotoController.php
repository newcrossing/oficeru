<?php

namespace App\Http\Controllers;

use App\Models\Foto;

class FotoController extends Controller
{
    public function destroy(int $id)
    {
        // один UPDATE (soft delete) без выборки модели; 0 строк — значит фото нет
        if (!Foto::whereKey($id)->delete()) {
            abort(404);
        }

        return redirect()->back()->with('success', 'Фото удалено.');
    }
}
