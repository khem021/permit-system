<?php
declare(strict_types=1);

namespace App\Controllers\Applicant;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Models\ApplicationRepo;
use App\Models\BusinessRepo;
use App\Models\DocumentRepo;
use App\Models\PermitTypeRepo;
use App\Models\ReferenceRepo;
use App\Services\Assessment;
use App\Services\Workflow;

final class ApplicationController extends Controller
{
    /** Permit types filed against a business rather than a person. */
    private const ESTABLISHMENT_PERMITS = ['BP', 'SAN'];

    public function index(Request $request): void
    {
        $applicantId = $this->applicantId();
        $status = (string) $request->input('status', '');
        $this->view('applicant/applications', [
            'title'        => 'My applications',
            'applications' => ApplicationRepo::forApplicant($applicantId, $request->page(), $status),
            'status'       => $status,
            'businesses'   => BusinessRepo::forApplicant($applicantId),
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('applicant/application_create', [
            'title'      => 'File an application',
            'types'      => PermitTypeRepo::all(true),
            'businesses' => BusinessRepo::forApplicant($this->applicantId()),
            'cities'     => ReferenceRepo::cities(),
            'barangaysByCity' => ReferenceRepo::barangaysByCity(),
            'psic'       => ReferenceRepo::psicClasses(),
            'establishmentPermits' => self::ESTABLISHMENT_PERMITS,
        ]);
    }

    public function store(Request $request): void
    {
        $applicantId = $this->applicantId();
        $typeId = $request->int('permit_type_id');
        $type   = PermitTypeRepo::find($typeId);
        $kind   = (string) $request->input('application_kind', 'new');

        $errors = [];
        if ($type === null || (int) $type['is_active'] !== 1) {
            $errors['permit_type_id'] = 'Choose a permit type that is open for applications.';
        }
        if (!in_array($kind, ['new', 'renewal'], true)) {
            $errors['application_kind'] = 'Choose new or renewal.';
        }
        if ($kind === 'renewal' && $type !== null && (int) $type['renewable'] !== 1) {
            $errors['application_kind'] = 'That permit type is not renewable.';
        }
        if ($errors !== []) {
            $this->fail($errors, $request->post, '/my/applications/new');
        }

        $needsBusiness = in_array($type['code'], self::ESTABLISHMENT_PERMITS, true);
        $businessId    = null;
        $gross         = null;

        if ($needsBusiness) {
            $mode = (string) $request->input('business_mode', 'existing');
            if ($mode === 'existing') {
                $businessId = $request->int('business_id');
                if ($businessId < 1 || !BusinessRepo::ownedBy($businessId, $applicantId)) {
                    $errors['business_id'] = 'Select one of your registered businesses.';
                }
            } else {
                [$businessId, $businessErrors] = $this->createBusiness($request, $applicantId);
                $errors += $businessErrors;
            }

            if ($kind === 'renewal') {
                $grossRaw = str_replace(',', '', (string) $request->input('declared_gross_receipts', ''));
                if ($grossRaw === '' || !is_numeric($grossRaw) || (float) $grossRaw < 0) {
                    $errors['declared_gross_receipts'] = 'A renewal needs last year\'s gross receipts.';
                } else {
                    $gross = round((float) $grossRaw, 2);
                }
            }
        }

        if ($errors !== []) {
            $this->fail($errors, $request->post, '/my/applications/new');
        }

        $renewalOf = null;
        if ($kind === 'renewal' && $businessId !== null) {
            $previous = BusinessRepo::lastReleased($businessId, (int) $type['permit_type_id']);
            if ($previous === null) {
                $this->fail(
                    ['application_kind' => 'No released permit of this type exists for that business, so file it as new.'],
                    $request->post,
                    '/my/applications/new'
                );
            }
            $renewalOf = (int) $previous['application_id'];
        }

        $year = (int) date('Y');
        $id = ApplicationRepo::createDraft([
            'ref'        => ApplicationRepo::nextReference($type['code'], $year),
            'pt'         => (int) $type['permit_type_id'],
            'applicant'  => $applicantId,
            'business'   => $businessId,
            'kind'       => $kind,
            'renewal_of' => $renewalOf,
            'year'       => $year,
            'gross'      => $gross,
        ]);

        Session::flash('success', 'Draft created. Upload the required documents, then submit.');
        redirect('/my/applications/' . $id);
    }

    public function show(Request $request, array $params): void
    {
        $app = $this->findOwned((int) $params['id']);
        $id  = (int) $app['application_id'];

        $estimate = null;
        if ((float) $app['assessed_amount'] <= 0) {
            $estimate = Assessment::compute((int) $app['permit_type_id'], [
                'gross'      => $app['declared_gross_receipts'] !== null ? (float) $app['declared_gross_receipts'] : null,
                'capital'    => $app['capitalization'] !== null ? (float) $app['capitalization'] : null,
                'workers'    => (int) ($app['no_of_workers'] ?? 1),
                'floor_area' => (float) ($app['floor_area_sqm'] ?? 0),
            ]);
        }

        $this->view('applicant/application_show', [
            'title'        => $app['reference_no'],
            'app'          => $app,
            'requirements' => PermitTypeRepo::requirements((int) $app['permit_type_id'], $app['application_kind']),
            'documents'    => $this->documentsByRequirement($id),
            'timeline'     => ApplicationRepo::timeline($id),
            'assessment'   => ApplicationRepo::assessment($id),
            'estimate'     => $estimate,
            'payment'      => ApplicationRepo::payment($id),
            'permit'       => ApplicationRepo::permit($id),
            'inspections'  => ApplicationRepo::inspections($id),
            'missing'      => DocumentRepo::missingMandatory($id, (int) $app['permit_type_id'], $app['application_kind']),
            'actions'      => Workflow::allowedFor($app['status'], Auth::role()),
            'maxBytes'     => (int) Config::get('uploads.max_bytes'),
        ]);
    }

    public function upload(Request $request, array $params): void
    {
        $app = $this->findOwned((int) $params['id']);
        $id  = (int) $app['application_id'];

        if (!in_array($app['status'], ['DRAFT', 'RETURNED_FOR_COMPLIANCE'], true)) {
            Session::flash('error', 'Documents can only be uploaded while the application is a draft or returned for compliance.');
            redirect('/my/applications/' . $id);
        }

        $requirementId = $request->int('requirement_id');
        $requirement = null;
        foreach (PermitTypeRepo::requirements((int) $app['permit_type_id'], $app['application_kind']) as $row) {
            if ((int) $row['requirement_id'] === $requirementId) {
                $requirement = $row;
            }
        }
        if ($requirement === null) {
            throw new HttpException(422, 'That requirement does not belong to this application.');
        }

        $file = $request->files['document'] ?? null;
        $error = $this->validateUpload($file);
        if ($error !== null) {
            Session::flash('error', $error);
            redirect('/my/applications/' . $id);
        }

        $extension = $this->extensionFor((string) $file['tmp_name'], (string) $file['name']);
        $directory = Config::get('paths.uploads') . '/' . date('Y');
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Upload directory is not writable.');
        }
        $stored = bin2hex(random_bytes(16)) . '.' . $extension;
        $target = $directory . '/' . $stored;

        if (!move_uploaded_file($file['tmp_name'], $target)) {
            Session::flash('error', 'The upload could not be saved. Please try again.');
            redirect('/my/applications/' . $id);
        }

        // One current document per requirement: replace the previous upload.
        $previous = DocumentRepo::existingFor($id, $requirementId);
        if ($previous !== null) {
            $this->deleteStoredFile((string) $previous['stored_name']);
            DocumentRepo::delete((int) $previous['document_id']);
        }

        DocumentRepo::create([
            'app'      => $id,
            'req'      => $requirementId,
            'stored'   => date('Y') . '/' . $stored,
            'original' => mb_substr(basename((string) $file['name']), 0, 200),
            'mime'     => (string) (new \finfo(FILEINFO_MIME_TYPE))->file($target),
            'size'     => (int) $file['size'],
            'sha'      => hash_file('sha256', $target),
        ]);

        Session::flash('success', $requirement['name'] . ' uploaded.');
        redirect('/my/applications/' . $id);
    }

    public function deleteDocument(Request $request, array $params): void
    {
        $app = $this->findOwned((int) $params['id']);
        $id  = (int) $app['application_id'];
        if (!in_array($app['status'], ['DRAFT', 'RETURNED_FOR_COMPLIANCE'], true)) {
            Session::flash('error', 'This application can no longer be edited.');
            redirect('/my/applications/' . $id);
        }
        $document = DocumentRepo::find((int) $params['document']);
        if ($document === null || (int) $document['application_id'] !== $id) {
            throw new HttpException(404);
        }
        $this->deleteStoredFile((string) $document['stored_name']);
        DocumentRepo::delete((int) $document['document_id']);
        Session::flash('success', 'Document removed.');
        redirect('/my/applications/' . $id);
    }

    public function submit(Request $request, array $params): void
    {
        $app = $this->findOwned((int) $params['id']);
        $id  = (int) $app['application_id'];

        $missing = DocumentRepo::missingMandatory($id, (int) $app['permit_type_id'], $app['application_kind']);
        if ($missing !== []) {
            Session::flash('error', 'Still missing: ' . implode(', ', array_column($missing, 'name')));
            redirect('/my/applications/' . $id);
        }

        $action = $app['status'] === 'RETURNED_FOR_COMPLIANCE' ? 'RESUBMIT' : 'SUBMIT';
        Workflow::transition($id, $action, ['remarks' => (string) $request->input('remarks', '')]);

        Session::flash('success', $action === 'SUBMIT'
            ? 'Application submitted. Track its progress on this page.'
            : 'Compliance documents resubmitted for review.');
        redirect('/my/applications/' . $id);
    }

    public function cancel(Request $request, array $params): void
    {
        $app = $this->findOwned((int) $params['id']);
        $id  = (int) $app['application_id'];
        $remarks = (string) $request->input('remarks', '');
        if (trim($remarks) === '') {
            Session::flash('error', 'Tell us why you are withdrawing the application.');
            redirect('/my/applications/' . $id);
        }
        Workflow::transition($id, 'CANCEL', ['remarks' => $remarks]);
        Session::flash('success', 'Application withdrawn.');
        redirect('/my/applications/' . $id);
    }

    /**
     * The issued permit, laid out for printing. The QR is a convenience: if it
     * cannot be produced the page still carries the verification code in full,
     * which is what /verify actually checks.
     */
    public function permit(Request $request, array $params): void
    {
        $app = $this->findOwned((int) $params['id']);
        $id  = (int) $app['application_id'];

        $permit = \App\Models\PermitRepo::sheetFor($id);
        if ($permit === null) {
            Session::flash('error', 'No permit has been issued for this application yet.');
            redirect('/my/applications/' . $id);
        }

        $verifyUrl = $this->absoluteUrl('/verify?code=' . $permit['verification_code']);
        $qr = null;
        try {
            $qr = \App\Services\QrSvg::render($verifyUrl, 112);
        } catch (\Throwable $e) {
            error_log('QR generation failed: ' . $e->getMessage());
        }

        \App\Core\View::render('permit_sheet', [
            'title'     => (string) $permit['permit_no'],
            'permit'    => $permit,
            'verifyUrl' => $verifyUrl,
            'qr'        => $qr,
            'backUrl'   => '/my/applications/' . $id,
        ], 'layout/print');
    }

    // ----------------------------------------------------------- internals --

    /**
     * A signed-in account has no applicant record until the profile form is
     * completed, because `applicants` carries NOT NULL columns registration
     * does not collect. Send them there rather than showing a dead end.
     */
    private function applicantId(): int
    {
        return $this->requireApplicantProfile();
    }

    /** Absolute URL, so the printed QR works away from this browser. */
    private function absoluteUrl(string $path): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        return $scheme . '://' . $host . url($path);
    }

    private function findOwned(int $id): array
    {
        $app = ApplicationRepo::detail($id);
        if ($app === null) {
            throw new HttpException(404);
        }
        $this->assertOwnedByApplicant($app);
        return $app;
    }

    private function documentsByRequirement(int $applicationId): array
    {
        $out = [];
        foreach (ApplicationRepo::documents($applicationId) as $document) {
            $out[(int) $document['requirement_id']] = $document;
        }
        return $out;
    }

    /** @return array{0:?int,1:array<string,string>} */
    private function createBusiness(Request $request, int $applicantId): array
    {
        $errors = [];
        $trade  = (string) $request->input('trade_name', '');
        $psic   = (string) $request->input('psic_code', '');
        $brgy   = (string) $request->input('psgc_brgy_code', '');
        $street = (string) $request->input('street_address', '');
        $regType = (string) $request->input('registration_type', 'sole_proprietorship');
        $capital = (float) str_replace(',', '', (string) $request->input('capitalization', '0'));
        $workers = $request->int('no_of_workers', 1);
        $area    = (float) str_replace(',', '', (string) $request->input('floor_area_sqm', '0'));

        if ($trade === '') {
            $errors['trade_name'] = 'Business or trade name is required.';
        }
        if (ReferenceRepo::psic($psic) === null) {
            $errors['psic_code'] = 'Choose the line of business.';
        }
        if (ReferenceRepo::barangay($brgy) === null) {
            $errors['psgc_brgy_code'] = 'Choose the barangay of the establishment.';
        }
        if ($street === '') {
            $errors['street_address'] = 'Street address is required.';
        }
        if (!in_array($regType, ['sole_proprietorship', 'partnership', 'corporation', 'cooperative'], true)) {
            $errors['registration_type'] = 'Choose the registration type.';
        }
        if ($capital <= 0) {
            $errors['capitalization'] = 'Declare the capital investment.';
        }
        if ($workers < 1 || $workers > 10000) {
            $errors['no_of_workers'] = 'Number of workers must be at least 1.';
        }
        if ($errors !== []) {
            return [null, $errors];
        }

        $id = BusinessRepo::create([
            'owner'       => $applicantId,
            'trade'       => mb_substr($trade, 0, 200),
            'reg_type'    => $regType,
            'reg_no'      => $request->input('registration_no', '') !== '' ? $request->input('registration_no') : null,
            'psic'        => $psic,
            'capital'     => $capital,
            'workers'     => $workers,
            'floor_area'  => $area > 0 ? $area : null,
            'brgy'        => $brgy,
            'street'      => mb_substr($street, 0, 200),
            'established' => date('Y-m-d'),
        ]);
        return [$id, []];
    }

    private function validateUpload($file): ?string
    {
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return 'Choose a file to upload.';
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return 'The file did not upload completely. Please try again.';
        }
        $max = (int) Config::get('uploads.max_bytes');
        if ((int) $file['size'] > $max) {
            return sprintf('Files must be %d MB or smaller.', (int) round($max / 1048576));
        }
        if (!is_uploaded_file((string) $file['tmp_name'])) {
            return 'Invalid upload.';
        }
        if ($this->extensionFor((string) $file['tmp_name'], (string) $file['name']) === null) {
            return 'Only PDF, JPG and PNG files are accepted.';
        }
        return null;
    }

    /** Extension is derived from the real MIME type, not from the sent name. */
    private function extensionFor(string $tmpPath, string $originalName): ?string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
        $allowed = (array) Config::get('uploads.allowed');
        $claimed = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        foreach ($allowed as $extension => $mimes) {
            if (in_array($mime, $mimes, true)) {
                return $claimed === (string) $extension ? $claimed : (string) $extension;
            }
        }
        return null;
    }

    private function deleteStoredFile(string $storedName): void
    {
        $base = realpath((string) Config::get('paths.uploads'));
        $path = realpath($base . '/' . $storedName);
        if ($base !== false && $path !== false && strpos($path, $base) === 0 && is_file($path)) {
            @unlink($path);
        }
    }
}
