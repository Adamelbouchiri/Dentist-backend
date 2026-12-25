<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Encrypts existing medical forms and patient notes. BACK UP THE DATABASE FIRST.
 * Safe to run again if it stops half-way: values already encrypted are skipped.
 */
return new class extends Migration
{
    private const FORM = [
        'insurance', 'medication', 'medicationName', 'medicalHistory', 'otherCondition',
        'phone', 'email', 'address', 'emergencyContact',
    ];

    private const NULLABLE = ['medicationName', 'otherCondition', 'phone', 'email', 'address'];

    public function up(): void
    {
        // Encrypted values are longer than VARCHAR(255) and are not valid JSON.
        Schema::table('second_registrations', function (Blueprint $t) {
            foreach (self::FORM as $column) {
                $t->text($column)->nullable(in_array($column, self::NULLABLE, true))->change();
            }
        });

        $encrypt = fn (string $v) => $this->isEncrypted($v) ? $v : Crypt::encryptString($v);
        $this->rewrite('second_registrations', self::FORM, $encrypt);
        $this->rewrite('patient_notes', ['body'], $encrypt);
    }

    public function down(): void
    {
        // Columns stay TEXT: that is harmless and avoids cutting long values.
        $decrypt = fn (string $v) => $this->isEncrypted($v) ? Crypt::decryptString($v) : $v;
        $this->rewrite('second_registrations', self::FORM, $decrypt);
        $this->rewrite('patient_notes', ['body'], $decrypt);
    }

    private function rewrite(string $table, array $columns, callable $fn): void
    {
        DB::table($table)->select(['id', ...$columns])->chunkById(200, function ($rows) use ($table, $columns, $fn) {
            foreach ($rows as $row) {
                $values = [];
                foreach ($columns as $column) {
                    if ($row->$column !== null) {
                        $values[$column] = $fn((string) $row->$column);
                    }
                }
                if ($values) {
                    DB::table($table)->where('id', $row->id)->update($values);
                }
            }
        });
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
