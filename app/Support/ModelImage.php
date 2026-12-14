<?php

namespace App\Support;

/**
 * A picture as a model gets it (2026-09-30).
 *
 * No longer than 1568 px on its long side, which is what the providers read
 * anyway, and re-encoded as JPEG when it arrived big. A phone's 8 MB photo,
 * six of them on one question, was a request the provider refused and a
 * memory spike the server did not survive, and the farmer saw "Request
 * failed". Every AI call that carries a picture passes through here
 * (AiClient::pictures), so a chat photo, a gallery pick and a receipt are
 * all the same safe size. A PDF, or anything GD cannot read, goes as it is.
 */
class ModelImage
{
    public const MAX_SIDE = 1568;

    /** Above this many bytes a picture is redrawn even when its sides are small. */
    public const MAX_BYTES = 1_500_000;

    /** @return array{mime:string,data:string} from raw bytes */
    public static function fit(string $binary, string $mime): array
    {
        return self::fitRaw($binary, $mime);
    }

    /**
     * The same, for a picture already in the ['mime', 'data' => base64] shape.
     *
     * @param  array{mime:string,data:string}  $picture
     * @return array{mime:string,data:string}
     */
    public static function fitEncoded(array $picture): array
    {
        $mime = (string) ($picture['mime'] ?? '');
        $data = (string) ($picture['data'] ?? '');
        // Only images, and only big ones: base64 is four bytes for three.
        if (! str_starts_with($mime, 'image/') || strlen($data) * 3 / 4 <= self::MAX_BYTES && ! self::tooWide($data)) {
            return $picture;
        }
        $binary = base64_decode($data, true);

        return $binary === false ? $picture : self::fitRaw($binary, $mime);
    }

    /** @return array{mime:string,data:string} */
    private static function fitRaw(string $binary, string $mime): array
    {
        $as = ['mime' => $mime, 'data' => base64_encode($binary)];
        if (! str_starts_with($mime, 'image/') || ! function_exists('imagecreatefromstring')) {
            return $as;
        }
        $size = @getimagesizefromstring($binary);
        if (! $size || (strlen($binary) <= self::MAX_BYTES && max($size[0], $size[1]) <= self::MAX_SIDE)) {
            return $as;
        }
        if (! self::roomFor((int) $size[0], (int) $size[1])) {
            return $as;
        }
        $src = @imagecreatefromstring($binary);
        if (! $src) {
            return $as;
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        // A transparent picture goes onto white, as it would be seen on paper.
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);
        ob_start();
        imagejpeg($dst, null, 85);
        $out = (string) ob_get_clean();
        imagedestroy($dst);

        return $out !== '' ? ['mime' => 'image/jpeg', 'data' => base64_encode($out)] : $as;
    }

    /**
     * A phone photo shrunk as it arrives: at most $maxSide px, JPEG. The
     * browser does this before uploading; a page loaded before it learned
     * to (or a browser that cannot) still sends full size, and six of those
     * are what made a question fail. Anything unreadable is kept as sent.
     */
    public static function shrinkUpload(\Illuminate\Http\UploadedFile $file, int $maxSide = 2048): \Illuminate\Http\UploadedFile
    {
        try {
            $size = @getimagesize($file->getRealPath());
            if (! $size || ! function_exists('imagecreatefromstring')
                || ($file->getSize() <= self::MAX_BYTES && max($size[0], $size[1]) <= $maxSide)
                || ! self::roomFor((int) $size[0], (int) $size[1])) {
                return $file;
            }
            $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
            if (! $src) {
                return $file;
            }
            // A phone writes its photo sideways and says so in EXIF; drawn
            // upright here, since the redrawn copy carries no EXIF.
            $o = function_exists('exif_read_data') ? (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1) : 1;
            if ($o === 3) { $src = imagerotate($src, 180, 0); }
            if ($o === 6) { $src = imagerotate($src, -90, 0); }
            if ($o === 8) { $src = imagerotate($src, 90, 0); }
            [$w, $h] = [imagesx($src), imagesy($src)];
            $scale = min(1, $maxSide / max($w, $h));
            $dst = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
            imagedestroy($src);
            $tmp = tempnam(sys_get_temp_dir(), 'shr') . '.jpg';
            imagejpeg($dst, $tmp, 85);
            imagedestroy($dst);
            if (! is_file($tmp) || filesize($tmp) === 0 || filesize($tmp) >= $file->getSize()) {
                @unlink($tmp);

                return $file;
            }
            $name = preg_replace('/\.[^.]+$/', '', (string) $file->getClientOriginalName()) ?: 'photo';

            return new \Illuminate\Http\UploadedFile($tmp, $name . '.jpg', 'image/jpeg', null, true);
        } catch (\Throwable $e) {
            return $file;
        }
    }

    /**
     * Whether a picture of these sides can be decoded without the request
     * running out of memory: GD holds about five bytes a pixel, and a 50 MP
     * phone photo is a quarter of a gigabyte. The limit is raised for the
     * decode when it has to be (never past 2 GB); a picture too big even
     * for that is left as it is rather than taking the request down.
     */
    private static function roomFor(int $w, int $h): bool
    {
        $need = $w * $h * 5 + 32 * 1024 * 1024;
        $limit = self::bytes((string) ini_get('memory_limit'));
        if ($limit < 0) {
            return true;   // no limit
        }
        $want = memory_get_usage(true) + $need * 2;   // the source and the copy
        if ($want <= $limit) {
            return true;
        }
        if ($want > 2048 * 1024 * 1024) {
            return false;
        }

        return @ini_set('memory_limit', (string) (int) ceil($want / 1048576) . 'M') !== false;
    }

    private static function bytes(string $v): int
    {
        $v = trim($v);
        if ($v === '' || $v === '-1') {
            return -1;
        }
        $n = (int) $v;

        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1024 * 1024 * 1024,
            'm' => $n * 1024 * 1024,
            'k' => $n * 1024,
            default => $n,
        };
    }

    /**
     * Said to the model with a question that carries photos: look at every
     * one, say what is in them, and weigh them with anything attached. A
     * question with a report or a Realign reading attached was being
     * answered from the report alone.
     *
     * 2026-12-09, the owner: "Merong stripes as you see sa mais ko" with one
     * close leaf, and she renamed the stripes "patches in a line", read them
     * as windowpane feeding and led with a fall armyworm spray plan. Twice.
     * A photo is one leaf in one light; the farmer is standing in the field.
     * So the sign they name is the question, a sign with several look-alike
     * causes is answered with the likeliest few and the check between them,
     * and no spray is led with for an insect or disease nobody has found.
     * 2026-12-15 (the owner: no rule about one crop, fix how it works): the
     * example of corn stripes is gone from these words. What fixes the way
     * a photo is read is App\Support\PhotoLook, which has the photo looked
     * at first by a reader told no causes, and puts the field catalogue's
     * fitting causes for the crop beside it.
     */
    public static function lookLine(int $count): string
    {
        if ($count < 1) {
            return '';
        }
        $n = $count === 1 ? 'a photo' : $count . ' photos';

        return '[The farmer attached ' . $n . ' to this question. Look closely at every one of them. '
            . 'Begin by saying briefly what you actually see (the crop and its stage, the grain and leaf color, '
            . 'any pest, disease, damage or problem), then answer, weighing what the photos show together with '
            . 'anything attached above. If a photo and the attached material disagree, say so and trust the photo '
            . 'for what the field looks like now. Never say you cannot see photos that are attached.' . "\n"
            . 'What the farmer says they see is evidence as strong as the photo: they are standing in the field and see '
            . 'the whole crop, a photo shows one part of it in one light. If they name a sign (stripes, spots, holes, '
            . 'yellowing, burning, curling, wilting), find that sign in the photo and answer about that sign first, in their '
            . 'words. Never turn it into a different sign. If you also notice something else, say so separately after. '
            . 'Trusting the photo is only ever against the attached material, never against what the farmer tells you.' . "\n"
            . 'Many signs have several causes that look alike in a photo: a nutrient shortage, a disease, an insect, a '
            . 'chemical burn, the weather or the variety itself. When that is so, do not pick one: name the two or three '
            . 'likeliest for this crop, stage and sign, say for each '
            . 'what the farmer can check in the field to tell them apart (which leaves, old or new, where on the leaf, how '
            . 'many plants, what is under the leaf or in the whorl, what was applied lately), and say which one you lean to '
            . 'and why. Give the full treatment only for a cause you are fairly sure of. Do not lead with a spray for an '
            . 'insect or a disease nobody has found in the field yet: say what to look for first, then what to use once it is '
            . 'found.]' . "\n\n";
    }

    /**
     * Said inside the history about an earlier question that carried photos:
     * the history is words only, and without this the next turn has no idea
     * the photos were ever seen (she denied seeing them when asked).
     */
    public static function sawLine(int $count): string
    {
        if ($count < 1) {
            return '';
        }

        return "\n[This message came with " . ($count === 1 ? 'a photo' : $count . ' photos')
            . '. You looked at them when you answered it, and your answer says what you saw. '
            . 'They are not re-sent with later questions: if asked about them again, rely on what you said you saw, '
            . 'and if you need to look again, ask the farmer to attach them again.]';
    }

    /** Whether an encoded picture is wider than a model reads, judged from its header alone. */
    private static function tooWide(string $data): bool
    {
        $head = base64_decode(substr($data, 0, 64 * 1024), false);
        if ($head === false || $head === '') {
            return false;
        }
        $size = @getimagesizefromstring($head);

        return $size && max($size[0], $size[1]) > self::MAX_SIDE;
    }
}
