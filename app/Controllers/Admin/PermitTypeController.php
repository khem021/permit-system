<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Models\PermitTypeRepo;

/**
 * Admin screens over the configuration tables. These are what make a new
 * permit type a data change rather than a code change.
 */
final class PermitTypeController extends Controller
{
    public function index(Request $request): void
    {
        $this->view('admin/permit_types', [
            'title' => 'Permit types',
            'types' => PermitTypeRepo::all(),
        ]);
    }

    public function show(Request $request, array $params): void
    {
        $type = $this->findOrFail((int) $params['id']);
        $this->view('admin/permit_type_show', [
            'title'        => $type['name'],
            'type'         => $type,
            'requirements' => PermitTypeRepo::requirements((int) $type['permit_type_id']),
            'routes'       => PermitTypeRepo::routes((int) $type['permit_type_id']),
            'fees'         => PermitTypeRepo::fees((int) $type['permit_type_id']),
            'offices'      => PermitTypeRepo::offices(),
        ]);
    }

    public function update(Request $request, array $params): void
    {
        $type = $this->findOrFail((int) $params['id']);
        $id   = (int) $type['permit_type_id'];

        $data = [
            'name'                => (string) $request->input('name', ''),
            'legal_basis'         => (string) $request->input('legal_basis', ''),
            'validity_months'     => $request->int('validity_months'),
            'prescribed_days'     => $request->int('prescribed_days'),
            'renewable'           => $request->has('renewable') ? 1 : 0,
            'requires_inspection' => $request->has('requires_inspection') ? 1 : 0,
        ];

        $errors = [];
        if ($data['name'] === '') {
            $errors['name'] = 'Name is required.';
        }
        if ($data['validity_months'] < 1 || $data['validity_months'] > 600) {
            $errors['validity_months'] = 'Validity must be between 1 and 600 months.';
        }
        if ($data['prescribed_days'] < 1 || $data['prescribed_days'] > 60) {
            $errors['prescribed_days'] = 'RA 11032 caps processing at 20 working days for highly technical transactions.';
        }
        if ($errors !== []) {
            $this->fail($errors, $request->post, '/admin/permit-types/' . $id);
        }

        PermitTypeRepo::update($id, $data);
        Session::flash('success', 'Permit type updated.');
        redirect('/admin/permit-types/' . $id);
    }

    public function toggle(Request $request, array $params): void
    {
        $type = $this->findOrFail((int) $params['id']);
        $active = (int) $type['is_active'] === 1;
        PermitTypeRepo::setActive((int) $type['permit_type_id'], !$active);
        Session::flash('success', $active
            ? 'Permit type closed to new applications.'
            : 'Permit type opened for applications.');
        redirect('/admin/permit-types/' . (int) $type['permit_type_id']);
    }

    public function addRequirement(Request $request, array $params): void
    {
        $type = $this->findOrFail((int) $params['id']);
        $id   = (int) $type['permit_type_id'];

        $code    = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', (string) $request->input('code', '')) ?? '');
        $name    = (string) $request->input('name', '');
        $applies = (string) $request->input('applies_to', 'both');

        $errors = [];
        if ($code === '') {
            $errors['code'] = 'A short code is required (letters, numbers, underscore).';
        }
        if ($name === '') {
            $errors['name'] = 'Describe the document the applicant must submit.';
        }
        if (!in_array($applies, ['both', 'new', 'renewal'], true)) {
            $errors['applies_to'] = 'Choose when this applies.';
        }
        foreach (PermitTypeRepo::requirements($id) as $existing) {
            if ($existing['code'] === $code) {
                $errors['code'] = 'That code is already used by this permit type.';
            }
        }
        if ($errors !== []) {
            $this->fail($errors, $request->post, '/admin/permit-types/' . $id);
        }

        PermitTypeRepo::addRequirement($id, [
            'code'         => $code,
            'name'         => $name,
            'applies_to'   => $applies,
            'is_mandatory' => $request->has('is_mandatory') ? 1 : 0,
        ]);
        Session::flash('success', 'Requirement added to the checklist.');
        redirect('/admin/permit-types/' . $id);
    }

    public function deleteRequirement(Request $request, array $params): void
    {
        $type = $this->findOrFail((int) $params['id']);
        $ok = PermitTypeRepo::deleteRequirement(
            (int) $type['permit_type_id'],
            (int) $params['requirement']
        );
        Session::flash($ok ? 'success' : 'error', $ok
            ? 'Requirement removed.'
            : 'That requirement cannot be removed: applicants have already uploaded documents against it.');
        redirect('/admin/permit-types/' . (int) $type['permit_type_id']);
    }

    public function updateFee(Request $request, array $params): void
    {
        $type = $this->findOrFail((int) $params['id']);
        $id   = (int) $type['permit_type_id'];
        $feeId = (int) $params['fee'];

        $basis = (string) $request->input('basis', 'fixed');
        $allowed = ['fixed', 'gross_receipts_bracket', 'per_sqm', 'percent_of_subtotal', 'per_worker'];
        $amount = (float) str_replace(',', '', (string) $request->input('amount', '0'));
        $rate   = (float) str_replace(',', '', (string) $request->input('rate_percent', '0'));

        $errors = [];
        if (!in_array($basis, $allowed, true)) {
            $errors['basis'] = 'Unknown basis.';
        }
        if ($amount < 0 || $amount > 9999999) {
            $errors['amount'] = 'Amount is out of range.';
        }
        if ($rate < 0 || $rate > 100) {
            $errors['rate_percent'] = 'Rate must be a percentage.';
        }
        if ($basis === 'percent_of_subtotal' && $rate <= 0) {
            $errors['rate_percent'] = 'A percentage basis needs a rate.';
        }
        if ($errors !== []) {
            $this->fail($errors, $request->post, '/admin/permit-types/' . $id);
        }

        PermitTypeRepo::updateFee($id, $feeId, [
            'name'         => (string) $request->input('name', ''),
            'basis'        => $basis,
            'amount'       => $amount,
            'rate_percent' => $rate,
        ]);
        Session::flash('success', 'Fee updated. New assessments use it immediately; existing ones are untouched.');
        redirect('/admin/permit-types/' . $id);
    }

    private function findOrFail(int $id): array
    {
        $type = PermitTypeRepo::find($id);
        if ($type === null) {
            throw new HttpException(404, 'Permit type not found.');
        }
        return $type;
    }
}
