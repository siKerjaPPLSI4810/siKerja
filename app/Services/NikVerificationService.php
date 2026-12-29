<?php

namespace App\Services;

use App\Models\JobseekerProfile;

class NikVerificationService
{
    /**
     * Daftar kode provinsi resmi Indonesia (2 digit pertama NIK).
     *
     * @var array<string, string>
     */
    public const PROVINCE_CODES = [
        '11' => 'Aceh',
        '12' => 'Sumatera Utara',
        '13' => 'Sumatera Barat',
        '14' => 'Riau',
        '15' => 'Jambi',
        '16' => 'Sumatera Selatan',
        '17' => 'Bengkulu',
        '18' => 'Lampung',
        '19' => 'Kepulauan Bangka Belitung',
        '21' => 'Kepulauan Riau',
        '31' => 'DKI Jakarta',
        '32' => 'Jawa Barat',
        '33' => 'Jawa Tengah',
        '34' => 'DI Yogyakarta',
        '35' => 'Jawa Timur',
        '36' => 'Banten',
        '51' => 'Bali',
        '52' => 'Nusa Tenggara Barat',
        '53' => 'Nusa Tenggara Timur',
        '61' => 'Kalimantan Barat',
        '62' => 'Kalimantan Tengah',
        '63' => 'Kalimantan Selatan',
        '64' => 'Kalimantan Timur',
        '65' => 'Kalimantan Utara',
        '71' => 'Sulawesi Utara',
        '72' => 'Sulawesi Tengah',
        '73' => 'Sulawesi Selatan',
        '74' => 'Sulawesi Tenggara',
        '75' => 'Gorontalo',
        '76' => 'Sulawesi Barat',
        '81' => 'Maluku',
        '82' => 'Maluku Utara',
        '91' => 'Papua',
        '92' => 'Papua Barat',
        '93' => 'Papua Selatan',
        '94' => 'Papua Tengah',
        '95' => 'Papua Pegunungan',
        '96' => 'Papua Barat Daya',
    ];

    /**
     * Memeriksa dan memvalidasi NIK pencari kerja (PBI 1.1.1).
     *
     * @return array{
     *     valid: bool,
     *     status_label: string,
     *     message: string,
     *     errors: array<int, string>,
     *     checks: array<string, array{label: string, passed: bool, detail: string}>,
     *     extracted: array{
     *         nik: string,
     *         province_code: string,
     *         province_name: string,
     *         city_code: string,
     *         district_code: string,
     *         birth_date: ?string,
     *         gender: ?string,
     *         serial_number: string,
     *         checked_at: string
     *     }
     * }
     */
    public function inspect(?string $rawNik, ?int $ignoreProfileId = null): array
    {
        $nik = trim((string) $rawNik);
        $errors = $this->formatErrors($nik);
        $formatValid = $errors === [];
        $region = $this->extractRegion($nik);

        $structureValid = $formatValid && $this->hasValidStructure($nik, $region);
        if ($formatValid && ! $structureValid) {
            $errors[] = 'NIK tidak valid: kode wilayah atau nomor urut pada NIK tidak sesuai format identitas kependudukan.';
        }

        $isUnique = $formatValid && $this->isUnique($nik, $ignoreProfileId);
        if ($formatValid && ! $isUnique) {
            $errors[] = 'NIK tidak valid karena sudah terdaftar (ganda). Satu NIK hanya dapat digunakan untuk satu akun pencari kerja.';
        }

        $valid = $errors === [];

        return [
            'valid' => $valid,
            'status_label' => $valid ? 'TERVERIFIKASI (VALID)' : 'DITOLAK (TIDAK VALID)',
            'message' => $valid
                ? 'Pemeriksaan berhasil: Identitas NIK 16 digit valid, unik, dan telah terverifikasi.'
                : $errors[0],
            'errors' => $errors,
            'checks' => [
                'format_16_digit' => $this->formatCheck($formatValid),
                'struktur_nik' => $this->structureCheck($structureValid, $region),
                'keunikan_nik' => $this->uniquenessCheck($formatValid, $isUnique),
            ],
            'extracted' => [
                'nik' => $nik,
                ...$region,
                ...$this->extractBirthData($nik, $formatValid),
                'checked_at' => now()->format('d M Y H:i:s'),
            ],
        ];
    }

    /**
     * Memeriksa bahwa NIK terisi, hanya berisi angka, dan tepat 16 digit.
     *
     * @return array<int, string>
     */
    private function formatErrors(string $nik): array
    {
        if ($nik === '') {
            return ['NIK wajib diisi untuk memverifikasi identitas pencari kerja.'];
        }

        $errors = [];
        if (! ctype_digit($nik)) {
            $errors[] = 'NIK tidak valid: hanya boleh berisi angka (0-9) tanpa spasi atau karakter khusus.';
        }
        if (strlen($nik) !== 16) {
            $errors[] = 'NIK tidak valid: wajib terdiri dari tepat 16 digit angka (saat ini '.strlen($nik).' digit).';
        }

        return $errors;
    }

    /**
     * Mengambil kode wilayah dan nomor urut dari NIK.
     *
     * @return array<string, string>
     */
    private function extractRegion(string $nik): array
    {
        $length = strlen($nik);
        $provinceCode = substr($nik, 0, 2);

        return [
            'province_code' => $provinceCode,
            'province_name' => self::PROVINCE_CODES[$provinceCode] ?? 'Wilayah Nasional (Kode '.$provinceCode.')',
            'city_code' => $length >= 4 ? substr($nik, 2, 2) : '--',
            'district_code' => $length >= 6 ? substr($nik, 4, 2) : '--',
            'serial_number' => $length >= 16 ? substr($nik, 12, 4) : '----',
        ];
    }

    /**
     * Menolak NIK yang semua digitnya sama atau yang kode wilayah dan nomor urutnya nol.
     *
     * @param  array<string, string>  $region
     */
    private function hasValidStructure(string $nik, array $region): bool
    {
        $allSameDigit = preg_match('/^(\d)\1{15}$/', $nik) === 1;
        $regionCodes = [$region['province_code'], $region['city_code'], $region['district_code']];

        return ! $allSameDigit
            && ! in_array('00', $regionCodes, true)
            && $region['serial_number'] !== '0000';
    }

    /**
     * Memastikan NIK belum dipakai oleh profil pencari kerja lain.
     */
    private function isUnique(string $nik, ?int $ignoreProfileId): bool
    {
        return JobseekerProfile::query()
            ->where('nik', $nik)
            ->when($ignoreProfileId !== null, fn ($query) => $query->where('id', '!=', $ignoreProfileId))
            ->doesntExist();
    }

    /**
     * Mengambil tanggal lahir dan jenis kelamin dari digit ke-7 sampai ke-12 (DDMMYY).
     * Tanggal lahir perempuan ditambah 40 pada NIK.
     *
     * @return array{birth_date: ?string, gender: ?string}
     */
    private function extractBirthData(string $nik, bool $formatValid): array
    {
        $unknown = ['birth_date' => null, 'gender' => null];
        if (! $formatValid) {
            return $unknown;
        }

        [$dayCode, $month, $shortYear] = array_map('intval', str_split(substr($nik, 6, 6), 2));
        $isFemale = $dayCode > 40;
        $day = $isFemale ? $dayCode - 40 : $dayCode;
        $year = ($shortYear <= (int) date('y') ? 2000 : 1900) + $shortYear;

        if (! checkdate($month, $day, $year)) {
            return $unknown;
        }

        return [
            'birth_date' => sprintf('%04d-%02d-%02d', $year, $month, $day),
            'gender' => $isFemale ? 'Perempuan' : 'Laki-laki',
        ];
    }

    /**
     * @return array{label: string, passed: bool, detail: string}
     */
    private function formatCheck(bool $formatValid): array
    {
        return [
            'label' => 'Panjang & Format 16 Digit Angka',
            'passed' => $formatValid,
            'detail' => $formatValid ? 'Sesuai (16 digit numerik)' : 'Tidak sesuai (harus tepat 16 digit angka)',
        ];
    }

    /**
     * @param  array<string, string>  $region
     * @return array{label: string, passed: bool, detail: string}
     */
    private function structureCheck(bool $structureValid, array $region): array
    {
        $regionCode = "{$region['province_code']}.{$region['city_code']}.{$region['district_code']}";

        return [
            'label' => 'Pemeriksaan Struktur & Kode Wilayah NIK',
            'passed' => $structureValid,
            'detail' => $structureValid
                ? "Kode Wilayah {$regionCode} ({$region['province_name']}) & No. Urut {$region['serial_number']} valid"
                : 'Kode wilayah atau nomor urut NIK tidak valid',
        ];
    }

    /**
     * @return array{label: string, passed: bool, detail: string}
     */
    private function uniquenessCheck(bool $formatValid, bool $isUnique): array
    {
        $detail = match (true) {
            ! $formatValid => 'Menunggu format NIK 16 digit yang valid',
            $isUnique => 'NIK belum terdaftar pada akun lain (Unik)',
            default => 'NIK sudah digunakan oleh akun lain (Ganda)',
        };

        return [
            'label' => 'Pemeriksaan NIK Tidak Ganda',
            'passed' => $isUnique,
            'detail' => $detail,
        ];
    }
}
