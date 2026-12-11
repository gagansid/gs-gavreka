<?php

namespace App\Contracts;

use App\Models\User;

/**
 * Domain contract for queued CSV bulk imports processed by ProcessCsvImportJob.
 */
interface CsvImportHandler
{
    /**
     * Human-readable module/import title displayed in Queue Monitor & notifications.
     */
    public function label(): string;

    /**
     * Permission string required to enqueue and execute this import (checked server-side).
     */
    public function requiredPermission(): string;

    /**
     * Normalized lowercase snake_case column names required in the CSV header.
     *
     * @return list<string>
     */
    public function expectedColumns(): array;

    /**
     * Optional sample data rows included when downloading the blank CSV template.
     *
     * @return list<list<string>>
     */
    public function sampleRows(): array;

    /**
     * Laravel validation rules applied to each normalized CSV row.
     *
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * Persists a single validated row inside a database transaction.
     *
     * @param  array<string, mixed>  $row
     */
    public function importRow(array $row, User $actor): void;
}
