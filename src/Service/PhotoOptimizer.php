<?php

namespace App\Service;

/**
 * Allège une photo déjà rangée sur le disque, sans différence visible ni changement de définition ou de format.
 *
 * - JPEG lourds : réencodés en qualité 90 progressive ; l'EXIF (date, orientation) et le profil de couleurs sont conservés.
 * - PNG : données recompressées, strictement sans perte.
 * - WebP, HEIC et HEIF : déjà compacts, laissés tels quels.
 *
 * Au moindre doute (fichier abîmé, HDR, mémoire insuffisante, gain trop faible), l'original est conservé.
 */
final class PhotoOptimizer
{
    /**
     * Comparé à WebP et AVIF : plus légers, mais ils lissent les détails fins de certaines photos.
     * JPEG 90 est le réglage le plus léger resté fidèle à l'original sur toutes les photos d'essai.
     */
    private const JPEG_QUALITY = 90;

    /** En dessous, le gain ne justifie pas un réencodage. */
    private const JPEG_MIN_SIZE = 512 * 1024;

    /** Gain minimal pour remplacer un JPEG : évite aussi de dégrader une photo déjà compressée. */
    private const JPEG_MIN_GAIN = 0.15;

    /** Au-delà (données décompressées), le niveau 9 prendrait une vingtaine de secondes : on passe au niveau 7. */
    private const PNG_MAX_LEVEL_SIZE = 8 * 1024 * 1024;

    /** Mémoire que l'on s'autorise à demander à PHP le temps du traitement (environ 48 mégapixels). */
    private const MAX_MEMORY = 512 * 1024 * 1024;

    /** @return int taille finale du fichier, en octets */
    public function optimize(string $path, string $mimeType): int
    {
        $originalSize = (int) filesize($path);
        $previousMemoryLimit = (string) ini_get('memory_limit');
        // Un simple avertissement de GD (JPEG tronqué…) doit faire abandonner : le résultat serait incomplet.
        set_error_handler(static function (int $level, string $message): never {
            throw new \RuntimeException($message);
        });

        try {
            // Le compteur repart à chaque photo : un envoi groupé ne doit pas être coupé en route.
            if ((int) ini_get('max_execution_time') > 0) {
                set_time_limit(60);
            }
            $optimized = match ($mimeType) {
                'image/jpeg' => $this->optimizeJpeg($path, $originalSize),
                'image/png' => $this->optimizePng($path, $originalSize),
                default => null,
            };
            if ($optimized !== null) {
                $this->replace($path, $optimized);

                return strlen($optimized);
            }
        } catch (\Throwable) {
            // L'optimisation est facultative : la photo d'origine reste en place.
        } finally {
            restore_error_handler();
            unset($optimized);
            // La restauration échoue sans gravité si la mémoire utilisée dépasse encore l'ancienne limite.
            @ini_set('memory_limit', $previousMemoryLimit);
        }

        return $originalSize;
    }

    private function optimizeJpeg(string $path, int $originalSize): ?string
    {
        if ($originalSize < self::JPEG_MIN_SIZE || !function_exists('imagecreatefromjpeg')) {
            return null;
        }
        $info = getimagesize($path);
        // Niveaux de gris et CMJN : GD ne sait pas les réécrire à l'identique.
        if ($info === false || ($info['channels'] ?? 0) !== 3) {
            return null;
        }
        // Image décodée (4 octets par pixel) + tampons de compression + fichiers source et résultat.
        if (!$this->reserveMemory($info[0] * $info[1] * 5 + $originalSize * 4)) {
            return null;
        }
        $source = (string) file_get_contents($path);
        // GD perdrait la carte de luminosité des photos HDR (iPhone, Pixel, Galaxy récents).
        foreach (['hdrgm', 'HDRGainMap', 'urn:iso:std:iso:ts:21496'] as $marker) {
            if (str_contains($source, $marker)) {
                return null;
            }
        }
        $metadata = $this->jpegMetadata($source);
        unset($source);

        $previousIgnoreWarning = ini_set('gd.jpeg_ignore_warning', '0');
        try {
            $image = imagecreatefromjpeg($path);
        } finally {
            ini_set('gd.jpeg_ignore_warning', (string) $previousIgnoreWarning);
        }
        if ($image === false) {
            return null;
        }
        imageinterlace($image, true);
        ob_start();
        try {
            $encoded = imagejpeg($image, null, self::JPEG_QUALITY);
        } finally {
            $jpeg = (string) ob_get_clean();
        }
        if (!$encoded || !str_starts_with($jpeg, "\xFF\xD8")) {
            return null;
        }
        // Les métadonnées se placent juste après le marqueur de début de fichier (2 octets).
        $jpeg = substr($jpeg, 0, 2).$metadata.substr($jpeg, 2);

        return strlen($jpeg) <= $originalSize * (1 - self::JPEG_MIN_GAIN) ? $jpeg : null;
    }

    /** Segments EXIF et profil de couleurs ICC, recopiés à l'octet près. */
    private function jpegMetadata(string $jpeg): string
    {
        $metadata = '';
        $length = strlen($jpeg);
        for ($offset = 2; $offset + 4 <= $length;) {
            if ($jpeg[$offset] !== "\xFF") {
                throw new \RuntimeException('Structure JPEG invalide.');
            }
            $marker = ord($jpeg[$offset + 1]);
            if ($marker === 0xFF) { // octet de remplissage
                ++$offset;
                continue;
            }
            if ($marker === 0xDA) { // début des données de l'image
                break;
            }
            $segmentLength = 2 + unpack('n', $jpeg, $offset + 2)[1];
            $segment = substr($jpeg, $offset, $segmentLength);
            if (($marker === 0xE1 && substr($segment, 4, 6) === "Exif\0\0")
                || ($marker === 0xE2 && substr($segment, 4, 12) === "ICC_PROFILE\0")) {
                $metadata .= $segment;
            }
            $offset += $segmentLength;
        }

        return $metadata;
    }

    /** Recompresse les blocs IDAT sans toucher aux pixels ni aux autres blocs (transparence, profil, 16 bits…). */
    private function optimizePng(string $path, int $originalSize): ?string
    {
        $info = getimagesize($path);
        if ($info === false) {
            return null;
        }
        // Au pire 4 canaux de 16 bits par pixel, plus les octets de filtre (7 passes au maximum en entrelacé).
        $maxRawSize = $info[0] * $info[1] * 8 + $info[1] * 14 + 64;
        if (!$this->reserveMemory($maxRawSize + $originalSize * 5)) {
            return null;
        }
        $png = (string) file_get_contents($path);
        $before = '';
        $data = '';
        $after = '';
        $length = strlen($png);
        for ($offset = 8; $offset + 12 <= $length;) {
            $chunkLength = 12 + unpack('N', $png, $offset)[1];
            $type = substr($png, $offset + 4, 4);
            if ($offset + $chunkLength > $length) {
                return null;
            }
            if ($type === 'IDAT') {
                $data .= substr($png, $offset + 8, $chunkLength - 12);
            } elseif ($type !== 'iDOT') { // bloc Apple qui pointe vers l'ancien découpage des données
                $chunk = substr($png, $offset, $chunkLength);
                $data === '' ? $before .= $chunk : $after .= $chunk;
            }
            $offset += $chunkLength;
            if ($type === 'IEND') {
                break;
            }
        }
        if ($data === '' || !str_ends_with($after, 'IEND'.pack('N', crc32('IEND')))) {
            return null;
        }
        $signature = substr($png, 0, 8);
        unset($png);
        $raw = (string) gzuncompress($data, $maxRawSize);
        unset($data);
        $data = 'IDAT'.gzcompress($raw, strlen($raw) > self::PNG_MAX_LEVEL_SIZE ? 7 : 9);
        unset($raw);
        $optimized = $signature.$before.pack('N', strlen($data) - 4).$data.pack('N', crc32($data)).$after;

        return strlen($optimized) < $originalSize ? $optimized : null;
    }

    /** Une mémoire dépassée est une erreur fatale, impossible à rattraper : on vérifie donc avant de décoder. */
    private function reserveMemory(int $bytes): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $needed = memory_get_usage(true) + $bytes + 8 * 1024 * 1024;
        if ($limit <= 0 || $needed <= $limit) {
            return true;
        }

        return $needed <= self::MAX_MEMORY && ini_set('memory_limit', (string) self::MAX_MEMORY) !== false;
    }

    /** Écrit à côté puis renomme : une coupure ne peut pas laisser une photo à moitié écrite. */
    private function replace(string $path, string $contents): void
    {
        $temporary = $path.'.tmp';
        try {
            if (file_put_contents($temporary, $contents) !== strlen($contents)) {
                throw new \RuntimeException('Écriture incomplète.');
            }
            rename($temporary, $path);
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
            clearstatcache(true, $path);
        }
    }
}
