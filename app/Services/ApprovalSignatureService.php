<?php

namespace App\Services;

use App\Models\User;
use App\Support\RoleCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalSignatureService
{
    private const TABLE = 'user_approval_signatures';
    private const WIDTH = 640;
    private const HEIGHT = 200;
    private const MAX_BYTES = 524288;

    public function canManageOwnSignature(?User $actor): bool
    {
        return $actor && $actor->is_active
            && ! session()->has('impersonated_by_user_id')
            && RoleCheck::has($actor, ['manager', 'director', 'operational_manager', 'admin', 'super_admin']);
    }

    public function current(User $actor): ?object
    {
        abort_unless($this->canManageOwnSignature($actor), 403);

        return DB::table(self::TABLE)->where('user_id', $actor->id)->first();
    }

    public function save(User $actor, string $source, string $encodedPng): void
    {
        abort_unless($this->canManageOwnSignature($actor), 403);

        if (! in_array($source, ['drawn', 'uploaded', 'typed'], true)) {
            throw ValidationException::withMessages(['signature' => 'Choose whether to type, draw, or upload your signature.']);
        }

        $png = $this->normalizePng($encodedPng);

        DB::transaction(function () use ($actor, $source, $png) {
            DB::table(self::TABLE)->upsert([
                'user_id' => $actor->id,
                'signature_source' => $source,
                'signature_png' => $png,
                'updated_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            ], ['user_id'], ['signature_source', 'signature_png', 'updated_at']);

            AuditService::log(
                action: 'APPROVAL_SIGNATURE_SAVED',
                tableName: self::TABLE,
                recordId: $actor->id,
                newValues: ['signature_source' => $source],
                userId: $actor->id,
            );
        });
    }

    private function normalizePng(string $encodedPng): string
    {
        $error = ['signature' => 'Draw a signature or choose a valid PNG or JPEG image.'];

        if (strlen($encodedPng) > 4 * (int) ceil(self::MAX_BYTES / 3)) {
            throw ValidationException::withMessages($error);
        }

        $bytes = base64_decode($encodedPng, true);
        $size = $bytes !== false && strlen($bytes) <= self::MAX_BYTES
            ? @getimagesizefromstring($bytes)
            : false;

        if ($size === false || $size[0] !== self::WIDTH || $size[1] !== self::HEIGHT || $size[2] !== IMAGETYPE_PNG) {
            throw ValidationException::withMessages($error);
        }

        if (! function_exists('imagecreatefromstring')) {
            throw ValidationException::withMessages(['signature' => 'Signature image processing is unavailable. Ask an administrator to enable PHP GD.']);
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw ValidationException::withMessages($error);
        }

        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, self::WIDTH, self::HEIGHT);

        if (! $this->hasVisibleInk($canvas)) {
            throw ValidationException::withMessages(['signature' => 'The signature image is blank.']);
        }

        ob_start();
        try {
            $written = imagepng($canvas);
            $png = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if (! $written || ! $png || strlen($png) > self::MAX_BYTES) {
            throw ValidationException::withMessages($error);
        }

        return $png;
    }

    private function hasVisibleInk(\GdImage $canvas): bool
    {
        for ($y = 0; $y < self::HEIGHT; $y++) {
            for ($x = 0; $x < self::WIDTH; $x++) {
                $color = imagecolorat($canvas, $x, $y);
                if (($color & 0xFF) < 225 || (($color >> 8) & 0xFF) < 225 || (($color >> 16) & 0xFF) < 225) {
                    return true;
                }
            }
        }

        return false;
    }
}
