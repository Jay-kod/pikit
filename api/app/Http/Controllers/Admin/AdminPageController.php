<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rider;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminPageController extends Controller
{
    public function dashboard(): View
    {
        return view('admin.app', ['adminSection' => 'dashboard']);
    }

    public function riderCreate(): View
    {
        return view('admin.app', ['adminSection' => 'rider-create']);
    }

    public function section(string $section): View
    {
        return view('admin.app', ['adminSection' => $section]);
    }

    public function riderDocument(Rider $rider): StreamedResponse
    {
        abort_if(
            blank($rider->id_document_path) || ! Storage::disk('private')->exists($rider->id_document_path),
            404,
        );

        return Storage::disk('private')->download($rider->id_document_path);
    }
}
