<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Events\NotificationAvailable;
use App\Models\Citizen;
use App\Models\CitizenDocument;
use App\Models\LetterRequest;
use App\Models\LetterRequestAttachment;
use App\Models\LetterType;
use App\Models\StaffAssignment;
use App\Services\DeathTemplateService;
use App\Services\LetterPdfService;
use App\Services\SignatureSpecimenNormalizer;
use App\Support\AdditionalLetterTemplateCatalog;
use App\Support\LetterNumberFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PublicLetterController extends Controller
{
    /** @var list<string> */
    private const ONLINE_CODES = [
        'SGC', 'FBWNI', 'SRBBM', 'SPKIA', 'SPKTP', 'SPKIAF', 'SPPWF', 'SPPWNI', 'SKDT', 'SKTS', 'SPTTS',
        'SKWKA', 'SPBNI', 'SPTMDK', 'SKDPAK', 'SPDP', 'SPTJP',
        'SKU', 'SKD', 'SKK', 'SKUM', 'SKP', 'RL', 'SKCK', 'SKTM', 'SKTMS', 'SKJG', 'SKBK',
        'SPCCP', 'SKKMP', 'SKUMN', 'SPNIK', 'SPNIP', 'SKTNB', 'FPDN', 'SKBKN', 'SPBML', 'SPOT',
        'SKTA', 'SKTH', 'SPKLC', 'SKC',
        'SPU', 'SKDN',
        'SKKL', 'PAK', 'SKAK', 'SPAKL', 'LPKL', 'FPK', 'LK', 'PPKT', 'LKLD', 'SPTJMPSI', 'SPTJMDK',
        'DKA', 'SKKM', 'DKS', 'DKU', 'DKP', 'DKC', 'DKR', 'DKF',
        'SKWNP', 'SPTKP', 'SKWHP', 'SKNNP', 'N1P', 'N2P', 'N4P', 'N5P', 'N6P', 'PNP', 'SKBK2', 'SPBMLP',
    ];

    /**
     * Surat yang boleh dipakai dalam alur pendaftaran warga baru sebelum
     * NIK-nya tersimpan sebagai citizen aktif.
     *
     * @var list<string>
     */
    private const NEW_RESIDENT_CODES = [
        'SPKTP', 'SPKIAF', 'FBWNI', 'PAK', 'SKDT', 'SKTS', 'SPTTS', 'SPPWNI', 'SPPWF', 'SPTJP',
    ];

    /**
     * Layanan Umum boleh diajukan oleh pemohon dari luar Kalurahan.
     * Daftar ini sengaja berbasis kode surat di backend, bukan nilai
     * service_flow dari client, agar layanan warga tidak ikut terbuka.
     *
     * @var list<string>
     */
    private const NON_RESIDENT_PUBLIC_CODES = [
        'SKU', 'SKP', 'SKK', 'SKJG',
    ];

    public function types(): JsonResponse
    {
        $types = LetterType::query()
            ->where('is_active', true)
            ->where('is_online', true)
            ->whereIn('code', self::ONLINE_CODES)
            ->with([
                'fields' => fn ($query) => $query->orderBy('sort_order'),
                'documents' => fn ($query) => $query->orderBy('letter_type_document_id'),
            ])
            ->orderBy('category')
            ->orderBy('letter_name')
            ->get()
            ->map(fn (LetterType $type) => $this->typePayload($type))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Data tipe surat online berhasil diambil.',
            'data' => $types,
        ]);
    }

    public function stats(): JsonResponse
    {
        $total = LetterRequest::query()->count();

        return response()->json([
            'success' => true,
            'message' => 'Statistik permohonan surat berhasil diambil.',
            'data' => [
                'total' => $total,
            ],
        ]);
    }

    public function checkNik(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'size:16', 'regex:/^\d{16}$/'],
        ]);

        $citizen = Citizen::query()
            ->where('national_id', $validated['nik'])
            ->where('status', 'Active')
            ->first();

        if (! $citizen) {
            return response()->json([
                'success' => true,
                'data' => [
                    'registered' => false,
                    'masked_name' => null,
                    'resident' => null,
                ],
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'registered' => true,
                'masked_name' => $this->maskedName($citizen->full_name),
                'resident' => $this->residentPayload($citizen),
            ],
        ]);
    }

    public function reusableDocuments(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'size:16', 'regex:/^\d{16}$/'],
            'letter_type_code' => ['required', 'string', Rule::in(self::ONLINE_CODES)],
        ]);

        $citizen = Citizen::query()
            ->where('national_id', $validated['nik'])
            ->where('status', 'Active')
            ->first();

        if (! $citizen) {
            return response()->json(['success' => true, 'data' => []]);
        }

        // Pengajuan yang dibuat sebelum fitur dokumen warga diperbaiki belum
        // memiliki citizen_document_id. Pulihkan lampiran lama yang file
        // fisiknya masih tersedia agar langsung bisa dipakai ulang.
        $this->backfillLegacyCitizenDocuments($citizen);

        $letterType = LetterType::query()
            ->where('code', $validated['letter_type_code'])
            ->with('documents')
            ->firstOrFail();

        // Kembalikan seluruh dokumen aktif milik warga yang ada di storage.
        // Frontend form yang akan mencocokkan dokumen mana yang sesuai dengan persyaratan surat.
        $documents = CitizenDocument::query()
            ->where('citizen_id', $citizen->citizen_id)
            ->where('is_active', true)
            ->latest('last_used_at')
            ->latest('citizen_document_id')
            ->get()
            ->filter(fn (CitizenDocument $document) => Storage::disk('local')->exists($document->storage_path) || Storage::disk('public')->exists($document->storage_path) || file_exists(storage_path('app/' . $document->storage_path)))
            ->map(fn (CitizenDocument $document) => [
                'citizen_document_id' => $document->citizen_document_id,
                'document_type' => $document->document_type,
                'file_name' => $document->file_name,
                'file_size' => $document->file_size,
                'uploaded_at' => $document->created_at?->toISOString(),
            ])
            ->values();

        return response()->json(['success' => true, 'data' => $documents]);
    }

    public function store(Request $request, SignatureSpecimenNormalizer $specimenNormalizer): JsonResponse
    {
        $validated = $request->validate([
            'letter_type_code' => ['required', 'string', Rule::in(self::ONLINE_CODES)],
            'applicant_name' => ['required', 'string', 'max:100'],
            'applicant_nik' => ['required', 'string', 'size:16', 'regex:/^\d{16}$/'],
            'applicant_phone' => ['nullable', 'string', 'max:15'],
            'applicant_address' => ['required', 'string', 'max:2000'],
            'form_data' => ['required'],
            'attachment_document_ids' => ['nullable', 'array'],
            'attachment_document_ids.*' => ['integer'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'reused_document_ids' => ['nullable', 'array'],
            'reused_document_ids.*' => ['integer'],
            'service_flow' => ['nullable', 'string', 'in:general,permit'],
            'is_new_resident' => ['nullable', 'boolean'],
        ]);

        $formData = $this->normalizeGenderFormData(
            $this->decodeFormData($validated['form_data']),
        );
        $letterType = LetterType::query()
            ->where('code', $validated['letter_type_code'])
            ->where('is_active', true)
            ->where('is_online', true)
            ->with(['fields', 'documents'])
            ->firstOrFail();

        $citizen = Citizen::query()
            ->where('national_id', $validated['applicant_nik'])
            ->where('status', 'Active')
            ->first();

        $isNewResident = (bool) ($validated['is_new_resident'] ?? false);
        $isAllowedNewResidentRegistration = $isNewResident
            && in_array($letterType->code, self::NEW_RESIDENT_CODES, true);
        $isAllowedNonResidentPublic = in_array($letterType->code, self::NON_RESIDENT_PUBLIC_CODES, true);

        if (! $citizen && ! $isAllowedNewResidentRegistration && ! $isAllowedNonResidentPublic) {
            throw ValidationException::withMessages([
                'applicant_nik' => 'NIK tidak terdaftar sebagai warga aktif.',
            ]);
        }

        $this->validatePublicFormData($letterType, $formData);

        $files = array_values($request->file('attachments', []));
        $documentIds = array_values($request->input('attachment_document_ids', []));
        $documentLabels = array_values((array) $request->input('attachment_document_labels', []));
        $reusedDocumentIds = array_filter(
            (array) ($validated['reused_document_ids'] ?? []),
            fn ($value) => filled($value),
        );
        $reusedDocumentLabels = (array) $request->input('reused_document_labels', []);

        if (count($files) !== count($documentIds)) {
            throw ValidationException::withMessages([
                'attachments' => 'Setiap lampiran harus memiliki tipe dokumen yang sesuai.',
            ]);
        }

        $documents = $letterType->documents->keyBy('letter_type_document_id');
        foreach ($documentIds as $index => $documentId) {
            if (! $documents->has((int) $documentId)) {
                throw ValidationException::withMessages([
                    'attachment_document_ids' => 'Tipe dokumen lampiran tidak sesuai dengan tipe surat.',
                ]);
            }

            $requirement = $documents->get((int) $documentId);
            if (
                isset($files[$index])
                && $specimenNormalizer->isSpecimen($requirement?->document_name)
                && ! in_array(strtolower($files[$index]->extension()), ['jpg', 'jpeg', 'png'], true)
            ) {
                throw ValidationException::withMessages([
                    "attachments.{$index}" => 'Spesimen tanda tangan harus berupa gambar JPG atau PNG.',
                ]);
            }
        }

        if ($reusedDocumentIds && ! $citizen) {
            throw ValidationException::withMessages([
                'reused_document_ids' => 'Dokumen tersimpan hanya dapat digunakan oleh warga yang sudah terdaftar.',
            ]);
        }

        $reusedDocuments = [];
        foreach ($reusedDocumentIds as $letterTypeDocumentId => $citizenDocumentId) {
            $requirement = $documents->get((int) $letterTypeDocumentId);
            if (! $requirement) {
                throw ValidationException::withMessages([
                    'reused_document_ids' => 'Jenis persyaratan dokumen tidak sesuai dengan surat.',
                ]);
            }

            $citizenDocument = CitizenDocument::query()
                ->where('citizen_document_id', (int) $citizenDocumentId)
                ->where('citizen_id', $citizen->citizen_id)
                ->where('is_active', true)
                ->first();

            $requirementType = $this->documentType($requirement->document_name);
            $frontendLabel = $reusedDocumentLabels[$letterTypeDocumentId] ?? null;
            $frontendType = $frontendLabel ? $this->documentType($frontendLabel) : null;

            // Dokumen dianggap cocok jika:
            // 1. Tipe persis sama dengan requirement database
            // 2. Tipe persis sama dengan tipe frontend label
            // 3. Requirement database adalah slot serbaguna (lainnya:*)
            // 4. Frontend label adalah slot serbaguna (lainnya:*)
            // 5. Dokumen citizen bertipe lainnya:* dan requirement bertipe lainnya:*
            // 6. Base type sama (misal ktp:applicant vs ktp:parent jika sama-sama KTP)
            $typeCompatible = $citizenDocument
                && (
                    $citizenDocument->document_type === $requirementType
                    || ($frontendType && $citizenDocument->document_type === $frontendType)
                    || str_starts_with($requirementType, 'lainnya:')
                    || ($frontendType && str_starts_with($frontendType, 'lainnya:'))
                    || (str_starts_with($citizenDocument->document_type, 'lainnya:') && str_starts_with($requirementType, 'lainnya:'))
                    || ($this->baseDocumentType($citizenDocument->document_type) === $this->baseDocumentType($requirementType))
                );

            if (! $citizenDocument || ! $typeCompatible) {
                throw ValidationException::withMessages([
                    'reused_document_ids' => 'Dokumen tersimpan tidak cocok dengan persyaratan surat atau sudah tidak tersedia.',
                ]);
            }

            $storageExists = Storage::disk('local')->exists($citizenDocument->storage_path);
            if (! $storageExists) {
                if (Storage::disk('public')->exists($citizenDocument->storage_path)) {
                    Storage::disk('local')->put(
                        $citizenDocument->storage_path,
                        Storage::disk('public')->get($citizenDocument->storage_path)
                    );
                    $storageExists = true;
                } elseif (file_exists(storage_path('app/' . $citizenDocument->storage_path))) {
                    Storage::disk('local')->put(
                        $citizenDocument->storage_path,
                        file_get_contents(storage_path('app/' . $citizenDocument->storage_path))
                    );
                    $storageExists = true;
                }
            }

            if (! $storageExists) {
                throw ValidationException::withMessages([
                    'reused_document_ids' => 'File dokumen tersimpan tidak ditemukan. Silakan unggah ulang dokumen tersebut.',
                ]);
            }

            $reusedDocuments[(int) $letterTypeDocumentId] = $citizenDocument;
        }

        $storedPaths = [];

        try {
            $letterRequest = DB::transaction(function () use (
                $validated,
                $formData,
                $letterType,
                $documents,
                $citizen,
                $files,
                $documentIds,
                $reusedDocuments,
                $isAllowedNewResidentRegistration,
                $specimenNormalizer,
                &$storedPaths,
            ): LetterRequest {
                $letterRequest = LetterRequest::create([
                    'citizen_id' => $citizen?->citizen_id,
                    'applicant_name' => $validated['applicant_name'],
                    'applicant_nik' => $validated['applicant_nik'],
                    'applicant_phone' => $validated['applicant_phone'] ?? null,
                    'applicant_address' => $validated['applicant_address'],
                    'letter_type_id' => $letterType->letter_type_id,
                    'signature_type' => $letterType->signature_method === 'digital' ? 'digital' : 'manual',
                    'source' => 'Online',
                    'form_data' => $formData,
                    'is_new_resident' => $isAllowedNewResidentRegistration,
                ]);

                foreach ($files as $index => $file) {
                    $requirement = $documents->get((int) $documentIds[$index]);
                    $docLabel = $documentLabels[$index] ?? $requirement?->document_name;
                    $isSpecimen = $specimenNormalizer->isSpecimen($docLabel ?: $requirement?->document_name);
                    $normalizedContents = $isSpecimen ? $specimenNormalizer->normalize($file) : null;
                    $storedName = $isSpecimen
                        ? $specimenNormalizer->fileName($file)
                        : $file->getClientOriginalName();

                    if ($normalizedContents !== null) {
                        $baseName = pathinfo($storedName, PATHINFO_FILENAME);
                        $storedPath = "letter-requests/{$letterRequest->letter_request_id}/{$baseName}_" . Str::uuid() . '.png';
                        Storage::disk('public')->put($storedPath, $normalizedContents);
                    } else {
                        $storedPath = $file->store("letter-requests/{$letterRequest->letter_request_id}", 'public');
                    }
                    $storedPaths[] = $storedPath;

                    LetterRequestAttachment::create([
                        'letter_request_id' => $letterRequest->letter_request_id,
                        'letter_type_document_id' => (int) $documentIds[$index],
                        'citizen_document_id' => $this->storeCitizenDocument(
                            $citizen,
                            $file,
                            $requirement,
                            $storedPaths,
                            $docLabel,
                            $normalizedContents,
                            $storedName,
                        ),
                        'document_type' => $this->documentType($docLabel ?: $requirement?->document_name),
                        'file_name' => $storedName,
                        'file_path' => Storage::disk('public')->url($storedPath),
                        'uploaded_at' => now(),
                    ]);
                }

                foreach ($reusedDocuments as $documentId => $citizenDocument) {
                    $sourceDisk = Storage::disk('local')->exists($citizenDocument->storage_path) ? 'local' : 'public';
                    $sourceContents = Storage::disk($sourceDisk)->get($citizenDocument->storage_path);
                    $requirement = $documents->get((int) $documentId);
                    $isSpecimen = $specimenNormalizer->isSpecimen($requirement?->document_name);
                    $requestContents = $isSpecimen
                        ? $specimenNormalizer->normalizeContents($sourceContents)
                        : $sourceContents;
                    $requestFileName = $isSpecimen
                        ? $specimenNormalizer->pngFileName($citizenDocument->file_name)
                        : $citizenDocument->file_name;
                    $requestPath = "letter-requests/{$letterRequest->letter_request_id}/" . uniqid('reused-', true) . '-' . $requestFileName;
                    Storage::disk('public')->put($requestPath, $requestContents);
                    $storedPaths[] = $requestPath;

                    LetterRequestAttachment::create([
                        'letter_request_id' => $letterRequest->letter_request_id,
                        'letter_type_document_id' => $documentId,
                        'citizen_document_id' => $citizenDocument->citizen_document_id,
                        'document_type' => $citizenDocument->document_type,
                        'file_name' => $requestFileName,
                        'file_path' => Storage::disk('public')->url($requestPath),
                        'uploaded_at' => now(),
                    ]);

                    $citizenDocument->update(['last_used_at' => now()]);
                }

                return $letterRequest;
            });
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $storedPath) {
                Storage::disk('public')->delete($storedPath);
            }

            throw $exception;
        }

        dispatch(function () use ($letterRequest) {
            rescue(fn () => event(new NotificationAvailable(
                'letter',
                (int) $letterRequest->letter_request_id,
                'created',
                now()->toISOString(),
            )));
        })->afterResponse();

        return response()->json([
            'success' => true,
            'message' => 'Permohonan surat berhasil dikirim.',
            'data' => [
                'request_code' => $letterRequest->request_code,
                'status' => $letterRequest->status,
                'submitted_at' => $letterRequest->submitted_at,
                'letter_type' => [
                    'code' => $letterType->code,
                    'name' => $letterType->letter_name,
                    'category' => $letterType->category,
                ],
            ],
        ], 201);
    }

    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'size:16', 'regex:/^\d{16}$/'],
            'request_code' => ['required', 'string', 'max:30'],
        ]);

        $letterRequest = LetterRequest::query()
            ->with('letterType')
            ->where('request_code', $validated['request_code'])
            ->where('applicant_nik', $validated['nik'])
            ->whereHas('letterType', fn ($query) => $query->where('is_online', true)->whereIn('code', self::ONLINE_CODES))
            ->first();

        return response()->json([
            'success' => true,
            'data' => $letterRequest ? [$this->lookupPayload($letterRequest)] : [],
        ]);
    }

    public function sharedLookup(Request $request): JsonResponse
    {
        $validated = $request->validate(['token' => ['required', 'string', 'max:4096']]);
        $letterRequest = $this->letterRequestFromShareToken($validated['token']);
        $letterRequest->loadMissing('letterType');

        return response()->json([
            'success' => true,
            'data' => [$this->lookupPayload($letterRequest)],
        ]);
    }

    public function pdf(
        Request $request,
        string $request_code,
        LetterPdfService $pdfService,
        DeathTemplateService $deathTemplateService,
    ) {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'size:16', 'regex:/^\d{16}$/'],
            'download' => ['sometimes', 'boolean'],
        ]);

        $letterRequest = LetterRequest::query()
            ->with(['citizen', 'letterType.signer', 'verifier', 'authorizedSigner'])
            ->where('request_code', $request_code)
            ->where('applicant_nik', $validated['nik'])
            ->whereHas('letterType', fn ($query) => $query->where('is_online', true)->whereIn('code', self::ONLINE_CODES))
            ->firstOrFail();

        if (! in_array($letterRequest->status, ['authorized', 'completed'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'PDF belum tersedia sebelum surat disetujui.',
            ], 422);
        }

        return $this->renderPublicPdf($request, $letterRequest, $pdfService, $deathTemplateService);
    }

    public function sharedPdf(
        Request $request,
        LetterPdfService $pdfService,
        DeathTemplateService $deathTemplateService,
    ) {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
            'download' => ['sometimes', 'boolean'],
        ]);
        $letterRequest = $this->letterRequestFromShareToken($validated['token'])
            ->load(['citizen', 'letterType.signer', 'verifier', 'authorizedSigner']);

        if (! in_array($letterRequest->status, ['authorized', 'completed'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'PDF belum tersedia karena pengajuan belum disetujui.',
            ], 422);
        }

        return $this->renderPublicPdf($request, $letterRequest, $pdfService, $deathTemplateService);
    }

    private function letterRequestFromShareToken(string $token): LetterRequest
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'token' => 'Tautan akses tidak valid atau sudah kedaluwarsa. Minta admin mengirim tautan baru.',
            ]);
        }

        if (! is_array($payload)
            || empty($payload['request_code'])
            || empty($payload['expires_at'])
            || (int) $payload['expires_at'] < now()->timestamp) {
            throw ValidationException::withMessages([
                'token' => 'Tautan akses tidak valid atau sudah kedaluwarsa. Minta admin mengirim tautan baru.',
            ]);
        }

        return LetterRequest::query()
            ->where('request_code', $payload['request_code'])
            ->whereHas('letterType', fn ($query) => $query->where('is_online', true)->whereIn('code', self::ONLINE_CODES))
            ->firstOrFail();
    }

    private function renderPublicPdf(
        Request $request,
        LetterRequest $letterRequest,
        LetterPdfService $pdfService,
        DeathTemplateService $deathTemplateService,
    ) {
        $code = strtoupper((string) ($letterRequest->letterType?->code ?? ''));
        $bladeView = (string) ($letterRequest->letterType?->blade_view ?? '');

        // Template kematian memakai normalizer khusus agar field camelCase dari
        // formulir public dapat dibaca oleh template Blade legacy.
        if ($code === 'SKKM' || str_starts_with($bladeView, 'letters.death.')) {
            $deathTemplate = $code === 'SKKM'
                ? 'death-certificate'
                : str($bladeView)->afterLast('.')->toString();

            if (! $deathTemplateService->hasTemplate($deathTemplate)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Template kematian untuk tipe surat ini belum tersedia.',
                ], 422);
            }

            $pdf = $deathTemplateService->pdf(
                $deathTemplate,
                $deathTemplateService->dataForRequest($letterRequest, $deathTemplate),
            );

            $filename = ($letterRequest->request_code ?: 'surat') . '.pdf';

            return $request->boolean('download')
                ? $pdf->download($filename)
                : $pdf->stream($filename);
        }

        $template = $pdfService->resolveTemplate($letterRequest);
        if (! $template) {
            return response()->json([
                'success' => false,
                'message' => 'Template PDF untuk tipe surat ini belum tersedia.',
            ], 422);
        }

        $pdf = $pdfService->pdf(
            $pdfService->viewName($template),
            $pdfService->viewData($letterRequest, $template),
        );

        $filename = ($letterRequest->request_code ?: 'surat') . '.pdf';

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    private function typePayload(LetterType $type): array
    {
        return [
            'letter_type_id' => $type->letter_type_id,
            'code' => $type->code,
            'letter_name' => $type->letter_name,
            'category' => $type->category,
            'processing_time' => $type->processing_time,
            'signature_method' => $type->signature_method,
            'fields' => $type->fields->map(fn ($field) => [
                'field_id' => $field->field_id,
                'field_label' => $field->field_label,
                'field_key' => $field->field_key,
                'field_type' => $field->field_type,
                'is_required' => $type->code === 'SPTJMDK'
                    && in_array($field->field_key, AdditionalLetterTemplateCatalog::OPTIONAL_BIRTH_STATEMENT_FIELDS, true)
                        ? false
                        : $field->is_required,
                'options' => $field->options,
                'sort_order' => $field->sort_order,
            ])->values(),
            'documents' => $type->documents->map(fn ($document) => [
                'letter_type_document_id' => $document->letter_type_document_id,
                'document_name' => $document->document_name,
                'description' => $document->description,
                'is_required' => $document->is_required,
                'document_type' => $this->documentType($document->document_name),
            ])->values(),
        ];
    }

    private function documentType(?string $name): string
    {
        $name = strtolower(trim((string) $name));
        $name = trim(preg_replace('/[^a-z0-9]+/', ' ', $name) ?: '');

        $base = match (true) {
            // Guard: surat kehilangan/dari kepolisian harus masuk lainnya, bukan ktp
            str_contains($name, 'kehilangan') || str_contains($name, 'kepolisian') || str_contains($name, 'laporan polisi') => 'lainnya',
            str_contains($name, 'kartu keluarga') || preg_match('/\bkk\b/', $name) === 1 => 'kk',
            str_contains($name, 'paspor') || str_contains($name, 'passport') => 'paspor',
            str_contains($name, 'akta kelahiran') || str_contains($name, 'akta lahir') || str_contains($name, 'surat keterangan lahir') => 'akta_kelahiran',
            str_contains($name, 'akta perkawinan') || str_contains($name, 'buku nikah') || str_contains($name, 'akta nikah') => 'akta_perkawinan',
            str_contains($name, 'akta perceraian') || str_contains($name, 'surat cerai') || str_contains($name, 'cerai') => 'akta_perceraian',
            str_contains($name, 'surat kematian') || str_contains($name, 'akta kematian') || str_contains($name, 'meninggal') || str_contains($name, 'almarhum') => 'surat_kematian',
            // 'foto' hanya cocok bila tidak ada 'fotokopi'/'fotocopy' dalam nama
            str_contains($name, 'pas foto') || str_contains($name, 'pass photo')
                || (str_contains($name, 'foto') && ! str_contains($name, 'fotokopi') && ! str_contains($name, 'fotocopy')) => 'pas_foto',
            str_contains($name, 'pbb') => 'pbb',
            str_contains($name, 'shm') || str_contains($name, 'letter c') => 'letter_c',
            str_contains($name, 'rt rw') || str_contains($name, 'rt atau rw') => 'surat_rt_rw',
            str_contains($name, 'ktp') || str_contains($name, 'kartu tanda penduduk') => 'ktp',
            default => 'lainnya',
        };

        if (! in_array($base, ['ktp', 'kk', 'akta_kelahiran', 'akta_perkawinan', 'akta_perceraian', 'surat_kematian', 'paspor'], true)) {
            return $base === 'lainnya'
                ? 'lainnya:' . mb_substr($name !== '' ? $name : 'dokumen', 0, 71)
                : $base;
        }

        $scope = match (true) {
            str_contains($name, 'pasangan') || str_contains($name, 'suami') || str_contains($name, 'istri') || str_contains($name, 'calon') => 'spouse',
            str_contains($name, 'ayah') || str_contains($name, 'ibu') || str_contains($name, 'orang tua') || str_contains($name, 'wali') => 'parent',
            str_contains($name, 'ahli waris') => 'heir',
            str_contains($name, 'saksi') => 'witness',
            str_contains($name, 'penerima kuasa') || str_contains($name, 'pemberi kuasa') => 'attorney',
            str_contains($name, 'kematian') || str_contains($name, 'meninggal') || str_contains($name, 'almarhum') || str_contains($name, 'jenazah') => 'deceased',
            default => 'applicant',
        };

        return "{$base}:{$scope}";
    }

    private function baseDocumentType(string $type): string
    {
        return explode(':', $type, 2)[0];
    }

    private function storeCitizenDocument(
        ?Citizen $citizen,
        $file,
        $requirement,
        array &$storedPaths,
        ?string $docLabel = null,
        ?string $normalizedContents = null,
        ?string $storedName = null,
    ): ?int
    {
        if (! $citizen || ! $requirement) {
            return null;
        }

        $hash = $normalizedContents !== null
            ? hash('sha256', $normalizedContents)
            : hash_file('sha256', $file->getRealPath());
        $type = $this->documentType($docLabel ?: $requirement->document_name);
        $extension = $normalizedContents !== null ? 'png' : strtolower($file->getClientOriginalExtension() ?: 'bin');
        $privatePath = "citizen-documents/{$citizen->citizen_id}/{$hash}.{$extension}";

        if (! Storage::disk('local')->exists($privatePath)) {
            if ($normalizedContents !== null) {
                Storage::disk('local')->put($privatePath, $normalizedContents);
            } else {
                Storage::disk('local')->putFileAs(
                    "citizen-documents/{$citizen->citizen_id}",
                    $file,
                    "{$hash}.{$extension}",
                );
            }
        }

        $document = CitizenDocument::query()->firstOrCreate(
            [
                'citizen_id' => $citizen->citizen_id,
                'document_type' => $type,
                'file_hash' => $hash,
            ],
            [
                'file_name' => $storedName ?? $file->getClientOriginalName(),
                'storage_path' => $privatePath,
                'mime_type' => $normalizedContents !== null ? 'image/png' : $file->getMimeType(),
                'file_size' => $normalizedContents !== null ? strlen($normalizedContents) : $file->getSize(),
                'is_active' => true,
            ],
        );

        $document->update([
            'file_name' => $file->getClientOriginalName(),
            'is_active' => true,
            'last_used_at' => now(),
        ]);

        return $document->citizen_document_id;
    }

    private function backfillLegacyCitizenDocuments(Citizen $citizen): void
    {
        $attachments = LetterRequestAttachment::query()
            ->whereHas('letterRequest', fn ($query) => $query->where('citizen_id', $citizen->citizen_id))
            ->where(function ($query): void {
                $query->whereNull('citizen_document_id')
                    ->orWhereHas('citizenDocument', fn ($documentQuery) => $documentQuery->where('document_type', 'lainnya'))
                    ->orWhere(function ($legacyKtpQuery): void {
                        $legacyKtpQuery
                            ->where('document_type', 'kk:applicant')
                            ->whereHas('letterRequest.letterType', fn ($typeQuery) => $typeQuery->where('code', 'SPKTP'));
                    });
            })
            ->with(['letterTypeDocument', 'citizenDocument', 'letterRequest.letterType.documents'])
            ->get();

        // Versi lama public mengirimkan "Pas foto" dengan ID persyaratan KK.
        // Bila satu pengajuan KTP memiliki dua lampiran pada ID KK dengan file
        // berbeda, lampiran kedua adalah pas foto sesuai urutan form publik.
        $legacyPhotoRequirements = [];
        foreach ($attachments->groupBy('letter_request_id') as $requestAttachments) {
            $letterType = $requestAttachments->first()?->letterRequest?->letterType;
            if ($letterType?->code !== 'SPKTP') continue;

            $photoRequirement = $letterType->documents->first(
                fn ($document): bool => preg_match('/pas\s*foto|pass\s*photo/i', (string) $document->document_name) === 1,
            );
            if (! $photoRequirement) continue;

            foreach ($requestAttachments->groupBy('letter_type_document_id') as $sameRequirement) {
                if ($sameRequirement->count() < 2) continue;
                $seenHashes = [];
                foreach ($sameRequirement as $attachment) {
                    $publicPath = (string) $attachment->file_path;
                    $publicPath = (string) (parse_url($publicPath, PHP_URL_PATH) ?: $publicPath);
                    $publicPath = preg_replace('#^/storage/#', '', $publicPath) ?: $publicPath;
                    if (! Storage::disk('public')->exists($publicPath)) continue;

                    $hash = hash('sha256', Storage::disk('public')->get($publicPath));
                    if ($seenHashes !== [] && ! in_array($hash, $seenHashes, true)) {
                        $legacyPhotoRequirements[$attachment->attachment_id] = $photoRequirement;
                    }
                    $seenHashes[] = $hash;
                }
            }
        }

        foreach ($attachments as $attachment) {
            $publicPath = (string) $attachment->file_path;
            $publicPath = (string) (parse_url($publicPath, PHP_URL_PATH) ?: $publicPath);
            $publicPath = preg_replace('#^/storage/#', '', $publicPath) ?: $publicPath;

            if (! Storage::disk('public')->exists($publicPath)) {
                continue;
            }

            $contents = Storage::disk('public')->get($publicPath);
            $hash = hash('sha256', $contents);
            $requirement = $legacyPhotoRequirements[$attachment->attachment_id] ?? $attachment->letterTypeDocument;
            $requirementName = $requirement?->document_name ?: $attachment->document_type;
            $type = $this->documentType($requirementName);
            $extension = strtolower(pathinfo($attachment->file_name, PATHINFO_EXTENSION) ?: 'bin');
            $privatePath = "citizen-documents/{$citizen->citizen_id}/{$hash}.{$extension}";

            if (! Storage::disk('local')->exists($privatePath)) {
                Storage::disk('local')->put($privatePath, $contents);
            }

            $document = CitizenDocument::query()->firstOrCreate(
                [
                    'citizen_id' => $citizen->citizen_id,
                    'document_type' => $type,
                    'file_hash' => $hash,
                ],
                [
                    'file_name' => $attachment->file_name,
                    'storage_path' => $privatePath,
                    'mime_type' => Storage::disk('public')->mimeType($publicPath),
                    'file_size' => Storage::disk('public')->size($publicPath),
                    'is_active' => true,
                    'last_used_at' => now(),
                ],
            );

            $attachment->update([
                'letter_type_document_id' => $requirement?->letter_type_document_id ?? $attachment->letter_type_document_id,
                'citizen_document_id' => $document->citizen_document_id,
                'document_type' => $type,
            ]);
        }
    }

    /**
     * Sinkronisasi satu kali untuk lampiran lama yang dibuat sebelum citizen_documents.
     * Dipakai endpoint admin agar dokumen historis juga muncul pada Data Warga.
     */
    public function syncLegacyDocuments(Citizen $citizen): void
    {
        $this->backfillLegacyCitizenDocuments($citizen);
    }

    private function residentPayload(Citizen $citizen): array
    {
        $headOfFamilyName = null;
        // Relasi NIK adalah sumber utama; pencarian dalam KK tetap menjadi
        // fallback untuk data lama yang belum mengisi spouse_national_id.
        $spouse = $citizen->spouse;
        if (filled($citizen->family_card_number)) {
            $familyMembers = Citizen::query()
                ->where('family_card_number', $citizen->family_card_number)
                ->where('status', 'Active')
                ->get();

            $headOfFamilyName = $familyMembers
                ->first(function (Citizen $member): bool {
                    return preg_match('/kepala|kk/i', (string) $member->family_relationship) === 1;
                })
                ?->full_name;

            $spouseRelations = $this->spouseRelationsFor($citizen);
            if ($spouseRelations !== null && $this->isMarriedStatus($citizen->marital_status)) {
                $spouse = $familyMembers
                    ->where('citizen_id', '!=', $citizen->citizen_id)
                    ->filter(fn (Citizen $member): bool => $this->isMarriedStatus($member->marital_status))
                    ->first(function (Citizen $member) use ($spouseRelations, $citizen): bool {
                        $relation = strtolower((string) $member->family_relationship);
                        $relationMatches = collect($spouseRelations)->contains(
                            fn (string $allowed): bool => str_contains($relation, $allowed),
                        );
                        if (!$relationMatches) return false;

                        $gender = strtolower((string) $citizen->gender);
                        $memberGender = strtolower((string) $member->gender);
                        return ($gender === 'laki-laki' && $memberGender === 'perempuan')
                            || ($gender === 'perempuan' && $memberGender === 'laki-laki');
                    });
            }

            if ($headOfFamilyName === null) {
                $headOfFamilyName = $familyMembers
                    ->first(function (Citizen $member): bool {
                        return preg_match('/kepala|kk/i', (string) $member->family_relationship) === 1;
                    })
                    ?->full_name;
            }
        }

        if ($headOfFamilyName === null && preg_match('/kepala|kk/i', (string) $citizen->family_relationship)) {
            $headOfFamilyName = $citizen->full_name;
        }

        // Resolve wilayah dari rantai rt_id → rts → rws → regions.
        // Kolom string rt lama dipakai sebagai fallback bila rt_id belum diisi.
        $rtModel  = $citizen->getRtModel();
        $rwModel  = $rtModel?->rw;
        $region   = $rwModel?->region;

        return [
            'nik'               => $citizen->national_id,
            'titleCode'         => null,
            'familyCardNumber'  => $citizen->family_card_number,
            'headOfFamilyName'  => $headOfFamilyName,
            'fullName'          => $citizen->full_name,
            'gender'            => $citizen->gender,
            'birthPlace'        => $citizen->birth_place,
            'birthDate'         => $citizen->birth_date?->format('Y-m-d'),
            'age'               => $citizen->age,
            'address'           => $citizen->address,
            'ktpAddress'        => $citizen->ktp_address ?: $citizen->address,
            // Wilayah dari FK chain; fallback ke kolom teks lama bila rt_id belum ada.
            'dusun'             => $region?->name,
            'rt'                => $rtModel?->number ?? $citizen->getAttribute('rt'),
            'rw'                => $rwModel?->number,
            'padukuhanId'       => $region?->region_id,
            'rwId'              => $rwModel?->id,
            'rtId'              => $rtModel?->id,
            'rtHeadName'        => $rtModel?->head_name,
            'rwHeadName'        => $rwModel?->head_name,
            'hamletHeadName'    => $region?->head_name,
            'phoneNumber'       => $citizen->phone_number,
            'birthCertificateStatus'  => $citizen->birth_certificate_status,
            'birthCertificateNumber'  => $citizen->birth_certificate_number,
            'bloodType'         => $citizen->blood_type,
            'occupation'        => $citizen->occupation,
            'education'         => $citizen->education,
            'maritalStatus'     => $citizen->marital_status,
            'marriageCertificateStatus' => $citizen->marriage_certificate_status,
            'marriageCertificateNumber' => $citizen->marriage_certificate_number,
            'marriageDate'      => $citizen->marriage_date?->format('Y-m-d'),
            'divorceCertificateStatus'  => $citizen->divorce_certificate_status,
            'divorceCertificateNumber'  => $citizen->divorce_certificate_number,
            'divorceDate'       => $citizen->divorce_date?->format('Y-m-d'),
            'familyRelationship'=> $citizen->family_relationship,
            'physicalDisability'=> $citizen->physical_disability,
            'disabilityStatus'  => $citizen->disability_status,
            'religion'          => $citizen->religion,
            'beliefOrganization'=> $citizen->belief_organization,
            'motherNationalId'  => $citizen->mother_national_id,
            'motherName'        => $citizen->mother?->full_name,
            'motherPerson'      => $this->personPayload($citizen->mother),
            'fatherNationalId'  => $citizen->father_national_id,
            'fatherName'        => $citizen->father?->full_name,
            'fatherPerson'      => $this->personPayload($citizen->father),
            'nationality'       => $citizen->nationality ?: 'WNI',
            'previousAddress'   => $citizen->previous_address,
            'passportNumber'    => $citizen->passport_number,
            'passportExpiryDate'=> $citizen->passport_expiry_date?->format('Y-m-d'),
            'spouse' => $spouse ? [
                'nik'                       => $spouse->national_id,
                'fullName'                  => $spouse->full_name,
                'gender'                    => $spouse->gender,
                'birthPlace'                => $spouse->birth_place,
                'birthDate'                 => $spouse->birth_date?->format('Y-m-d'),
                'birthPlaceDate'            => $this->formatBirthPlaceDate($spouse),
                'religion'                  => $spouse->religion,
                'occupation'                => $spouse->occupation,
                'address'                   => $spouse->address,
                'marriageCertificateNumber' => $spouse->marriage_certificate_number,
                'familyRelationship'        => $spouse->family_relationship,
            ] : null,
        ];
    }

    private function personPayload(?Citizen $person): ?array
    {
        return $person ? [
            'nik' => $person->national_id,
            'fullName' => $person->full_name,
            'birthPlace' => $person->birth_place,
            'birthDate' => $person->birth_date?->format('Y-m-d'),
            'gender' => $person->gender,
            'religion' => $person->religion,
            'occupation' => $person->occupation,
            'nationality' => $person->nationality ?: 'WNI',
            'address' => $person->address,
        ] : null;
    }

    private function areaHeadName(?string $position, string $column, mixed $id, ?string $fallback): ?string
    {
        if (!$id) return $fallback;

        $query = StaffAssignment::query()->active()->with('person')->where($column, $id);
        if ($position) $query->where('position', $position);
        else $query->whereNotNull('padukuhan_id');

        return $query->first()?->person?->name ?? $fallback;
    }

    private function isMarriedStatus(?string $status): bool
    {
        $value = strtolower(trim((string) $status));
        if ($value === '' || preg_match('/belum|cerai|janda|duda|jejaka|perawan/i', $value)) return false;

        return preg_match('/kawin|menikah/i', $value) === 1;
    }

    private function spouseRelationsFor(Citizen $citizen): ?array
    {
        $relation = strtolower(trim((string) $citizen->family_relationship));
        if ($relation === '' || preg_match('/anak|menantu|cucu|orang ?tua|saudara|famili/i', $relation)) return null;
        if (str_contains($relation, 'istri')) return ['suami', 'kepala'];
        if (str_contains($relation, 'suami')) return ['istri', 'kepala'];
        if (preg_match('/kepala|\bkk\b/i', $relation)) {
            return strtolower((string) $citizen->gender) === 'laki-laki' ? ['istri'] : ['suami'];
        }

        return null;
    }

    private function formatBirthPlaceDate(Citizen $citizen): ?string
    {
        $place = trim((string) $citizen->birth_place);
        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $date = $citizen->birth_date
            ? ltrim($citizen->birth_date->format('d'), '0') . ' '
                . ($monthNames[(int) $citizen->birth_date->format('n')] ?? $citizen->birth_date->format('F'))
                . ' ' . $citizen->birth_date->format('Y')
            : null;
        if ($place === '' && $date === null) return null;
        if ($place === '') return $date;
        if ($date === null) return $place;
        return $place . ', ' . $date;
    }

    private function maskedName(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '') return null;

        return mb_substr($name, 0, 1) . str_repeat('*', max(2, mb_strlen($name) - 1));
    }

    private function decodeFormData(mixed $value): array
    {
        if (is_array($value)) return $value;
        if (! is_string($value) || mb_strlen($value) > 200000) {
            throw ValidationException::withMessages(['form_data' => 'Data isian surat tidak valid.']);
        }

        try {
            $decoded = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::withMessages(['form_data' => 'Data isian surat harus berupa JSON yang valid.']);
        }

        if (! is_array($decoded)) {
            throw ValidationException::withMessages(['form_data' => 'Data isian surat harus berupa objek.']);
        }

        return $decoded;
    }

    /**
     * Dropdown publik menampilkan jenis kelamin dengan nomor ("1. Laki-laki"
     * / "2. Perempuan"), sedangkan metadata backend menyimpan nilai tanpa
     * nomor. Normalisasi dilakukan rekursif agar field pasangan/anak/baris
     * berulang juga tetap kompatibel.
     */
    private function normalizeGenderFormData(array $formData): array
    {
        foreach ($formData as $key => $value) {
            if (is_array($value)) {
                $formData[$key] = $this->normalizeGenderFormData($value);
                continue;
            }

            if (! is_string($key) || ! preg_match('/(?:gender|jenis[_-]?kelamin)/i', $key) || ! is_string($value)) {
                continue;
            }

            $bare = trim((string) preg_replace('/^\s*\d+\s*[.)\-:]\s*/', '', $value));
            if (strcasecmp($bare, 'laki-laki') === 0) {
                $formData[$key] = 'Laki-laki';
            } elseif (strcasecmp($bare, 'perempuan') === 0) {
                $formData[$key] = 'Perempuan';
            }
        }

        return $formData;
    }

    private function validatePublicFormData(LetterType $letterType, array $formData): void
    {
        if (count($formData) > 150) {
            throw ValidationException::withMessages(['form_data' => 'Jumlah field surat terlalu banyak.']);
        }

        // The public Vue forms intentionally use human-friendly field keys,
        // while legacy admin field seeders use template-specific keys. Keep
        // the stored payload compatible with LetterPdfService and validate
        // select values whenever a public key has a corresponding metadata
        // field. Required fields are also checked client-side before submit.
        $fields = $letterType->fields->keyBy('field_key');
        foreach ($formData as $key => $value) {
            if (! is_string($key) || mb_strlen($key) > 100) {
                throw ValidationException::withMessages(['form_data' => 'Kunci field surat tidak valid.']);
            }

            if ($fields->has($key) && $fields[$key]->field_type === 'select' && $value !== null && $value !== '') {
                $options = array_map('strval', $fields[$key]->options ?? []);
                if ($options !== [] && ! in_array((string) $value, $options, true)) {
                    throw ValidationException::withMessages([
                        "form_data.{$key}" => "Nilai field {$fields[$key]->field_label} tidak valid.",
                    ]);
                }
            }
        }
    }

    private function lookupPayload(LetterRequest $letterRequest): array
    {
        return [
            'request_code' => $letterRequest->request_code,
            'status' => $letterRequest->status,
            'letter_number' => LetterNumberFormatter::forDisplay(
                $letterRequest->letter_number,
                $letterRequest->letterType?->classification_index,
            ),
            'submitted_at' => $letterRequest->submitted_at,
            'verified_at' => $letterRequest->verified_at,
            'authorized_at' => $letterRequest->authorized_at,
            'completed_at' => $letterRequest->completed_at,
            'rejection_reason' => $letterRequest->status === 'rejected'
                ? $letterRequest->notes
                : null,
            'can_download' => in_array($letterRequest->status, ['authorized', 'completed'], true),
            'letter_type' => [
                'code' => $letterRequest->letterType?->code,
                'name' => $letterRequest->letterType?->letter_name,
                'category' => $letterRequest->letterType?->category,
                'processing_time' => $letterRequest->letterType?->processing_time,
            ],
        ];
    }
}
