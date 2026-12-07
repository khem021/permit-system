<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class DocumentRepo
{
    public static function find(int $id): ?array
    {
        return Database::first(
            'SELECT d.*, a.applicant_id, a.current_office_id, r.name AS requirement_name
               FROM application_documents d
               JOIN applications a ON a.application_id = d.application_id
               JOIN permit_type_documents r ON r.requirement_id = d.requirement_id
              WHERE d.document_id = :id',
            ['id' => $id]
        );
    }

    public static function existingFor(int $applicationId, int $requirementId): ?array
    {
        return Database::first(
            'SELECT * FROM application_documents
              WHERE application_id = :app AND requirement_id = :req
              ORDER BY document_id DESC LIMIT 1',
            ['app' => $applicationId, 'req' => $requirementId]
        );
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO application_documents
               (application_id, requirement_id, stored_name, original_name, mime_type,
                size_bytes, sha256, review_status, uploaded_at)
             VALUES (:app, :req, :stored, :original, :mime, :size, :sha, \'pending\', NOW())',
            $data
        );
    }

    public static function delete(int $documentId): void
    {
        Database::run('DELETE FROM application_documents WHERE document_id = :id', ['id' => $documentId]);
    }

    /** Mandatory requirements with nothing uploaded yet. */
    public static function missingMandatory(int $applicationId, int $permitTypeId, string $kind): array
    {
        return Database::select(
            'SELECT r.requirement_id, r.code, r.name
               FROM permit_type_documents r
               LEFT JOIN application_documents d
                      ON d.requirement_id = r.requirement_id AND d.application_id = :app
              WHERE r.permit_type_id = :pt
                AND r.is_mandatory = 1
                AND r.applies_to IN (\'both\', :kind)
                AND d.document_id IS NULL
              ORDER BY r.sort_order',
            ['app' => $applicationId, 'pt' => $permitTypeId, 'kind' => $kind]
        );
    }
}
