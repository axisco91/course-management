<?php

namespace App\Http\Controllers\Api;

use App\Helpers\GeneralHelpers;
use App\Models\TrainingAction;
use App\Models\TrainingActionFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TrainingActionFileController extends BaseController
{
    private const ALLOWED_MIMES = 'pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,gif,webp,zip,rar,txt,csv';
    private const MAX_FILE_SIZE_KB = 20480; // 20 MB

    /**
     * Listar archivos de una acción formativa.
     */
    public function index(Request $request, int $trainingActionId)
    {
        $mainCompanyId = GeneralHelpers::urlObtainCompanyId($request->headers->get('origin'), Auth::id());

        $trainingAction = TrainingAction::where('id', $trainingActionId)
            ->FilterMainCompany($mainCompanyId)
            ->first();

        if (!$trainingAction) {
            return response()->json([
                'success' => false,
                'message' => 'Acción Formativa no encontrada',
            ], 404);
        }

        $query = TrainingActionFile::where('training_action_id', $trainingAction->id)
            ->FilterMainCompany($mainCompanyId);

        $sort = (string) $request->get('sort', '-created_at');
        $dir = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $key = ltrim($sort, '-');

        $allowedSorts = ['name', 'original_filename', 'size', 'created_at'];
        if (in_array($key, $allowedSorts, true)) {
            $query->orderBy($key, $dir);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        if ($request->filled('perPage')) {
            $perPage = max(1, (int) $request->perPage);
            $paginator = $query->paginate($perPage);
            $paginationData = GeneralHelpers::generatePaginationData($paginator);

            return $this->sendResponse([
                'files' => $paginator->items(),
                'links' => $paginationData['links'],
                'meta' => $paginationData['meta'],
            ], trans('Obtenido con éxito'));
        }

        return $this->sendResponse([
            'files' => $query->get(),
        ], trans('Obtenido con éxito'));
    }

    /**
     * Subir un nuevo archivo a una acción formativa.
     */
    public function store(Request $request, int $trainingActionId)
    {
        $mainCompanyId = GeneralHelpers::urlObtainCompanyId($request->headers->get('origin'), Auth::id());

        $trainingAction = TrainingAction::where('id', $trainingActionId)
            ->FilterMainCompany($mainCompanyId)
            ->first();

        if (!$trainingAction) {
            return response()->json([
                'success' => false,
                'message' => 'Acción Formativa no encontrada',
            ], 404);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'file' => 'required|file|max:' . self::MAX_FILE_SIZE_KB . '|mimes:' . self::ALLOWED_MIMES,
        ]);

        $uploadedFile = $request->file('file');
        $extension = $uploadedFile->getClientOriginalExtension();
        $storedName = Str::uuid()->toString() . ($extension ? '.' . strtolower($extension) : '');
        $directory = 'training-actions/' . $trainingAction->id;
        $filePath = $uploadedFile->storeAs($directory, $storedName, 'local');

        $record = TrainingActionFile::create([
            'training_action_id' => $trainingAction->id,
            'name' => trim($validated['name']),
            'original_filename' => $uploadedFile->getClientOriginalName(),
            'file_path' => $filePath,
            'mime_type' => $uploadedFile->getClientMimeType(),
            'size' => $uploadedFile->getSize(),
            'main_company_id' => $mainCompanyId,
        ]);

        return $this->sendResponse([
            'file' => $record,
        ], trans('Guardado con éxito'), 201);
    }

    /**
     * Actualizar el nombre visible de un archivo.
     */
    public function update(Request $request, int $trainingActionId, int $fileId)
    {
        $mainCompanyId = GeneralHelpers::urlObtainCompanyId($request->headers->get('origin'), Auth::id());

        $file = TrainingActionFile::where('id', $fileId)
            ->where('training_action_id', $trainingActionId)
            ->FilterMainCompany($mainCompanyId)
            ->first();

        if (!$file) {
            return response()->json([
                'success' => false,
                'message' => 'Archivo no encontrado',
            ], 404);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $file->update([
            'name' => trim($validated['name']),
        ]);

        return $this->sendResponse([
            'file' => $file->fresh(),
        ], trans('Guardado con éxito'));
    }

    /**
     * Descargar o previsualizar un archivo.
     */
    public function download(Request $request, int $trainingActionId, int $fileId)
    {
        $mainCompanyId = GeneralHelpers::urlObtainCompanyId($request->headers->get('origin'), Auth::id());

        $file = TrainingActionFile::where('id', $fileId)
            ->where('training_action_id', $trainingActionId)
            ->FilterMainCompany($mainCompanyId)
            ->first();

        if (!$file || !Storage::disk('local')->exists($file->file_path)) {
            return response()->json([
                'success' => false,
                'message' => 'Archivo no encontrado',
            ], 404);
        }

        return Storage::disk('local')->download($file->file_path, $file->original_filename, [
            'Content-Type' => $file->mime_type ?: 'application/octet-stream',
        ]);
    }

    /**
     * Eliminar un archivo de una acción formativa.
     */
    public function destroy(Request $request, int $trainingActionId, int $fileId)
    {
        $mainCompanyId = GeneralHelpers::urlObtainCompanyId($request->headers->get('origin'), Auth::id());

        $file = TrainingActionFile::where('id', $fileId)
            ->where('training_action_id', $trainingActionId)
            ->FilterMainCompany($mainCompanyId)
            ->first();

        if (!$file) {
            return response()->json([
                'success' => false,
                'message' => 'Archivo no encontrado',
            ], 404);
        }

        if (Storage::disk('local')->exists($file->file_path)) {
            Storage::disk('local')->delete($file->file_path);
        }

        $file->delete();

        return $this->sendResponse([], trans('Eliminado con éxito'));
    }
}
