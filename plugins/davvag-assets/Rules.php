<?php
namespace davvag_assets;

class Fault extends \RuntimeException {
    public function __construct($message, public readonly int $status = 422) { parent::__construct($message); }
}

final class Rules {
    const MAX_BYTES = 20971520;
    public static function text($value, $name, $limit, $required = true) {
        if (!is_string($value)) throw new Fault($name.' must be text.');
        $value = trim($value);
        if (($required && $value === '') || mb_strlen($value) > $limit || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) throw new Fault('Enter a valid '.$name.'.');
        return $value;
    }
    public static function id($value) {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{32}$/D', $value)) throw new Fault('Invalid asset identifier.');
        return $value;
    }
    public static function profile($value) {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$value) || (int)$value > 2147483647) throw new Fault('An authenticated profile is required.', 401);
        return (int)$value;
    }
    public static function integer($value, $min, $max, $name) {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^(0|[1-9][0-9]*)$/D', (string)$value) || strlen((string)$value) > 10 || (int)$value < $min || (int)$value > $max) throw new Fault('Enter a valid '.$name.'.');
        return (int)$value;
    }
    public static function tags($tags) {
        if (is_string($tags)) $tags = explode(',', $tags);
        if (!is_array($tags) || count($tags) > 20) throw new Fault('Use up to 20 comma-separated tags.');
        $out = [];
        foreach ($tags as $tag) {
            $tag = mb_strtolower(self::text($tag, 'tag', 40, false));
            if ($tag !== '') $out[$tag] = $tag;
        }
        if (!$out) throw new Fault('Add at least one search tag.');
        return array_values($out);
    }
    public static function metadata($input) {
        if (!is_array($input)) throw new Fault('Asset details are required.');
        $title = self::text($input['title'] ?? '', 'title', 160);
        $description = self::text($input['description'] ?? '', 'description', 3000);
        $category = self::text($input['catogory'] ?? '', 'category', 80);
        $tags = self::tags($input['tags'] ?? []);
        $price = self::integer($input['priceCredits'] ?? 0, 0, 1000000000, 'credit price');
        return ['title'=>$title, 'description'=>$description, 'catogory'=>$category, 'tags_json'=>json_encode($tags, JSON_THROW_ON_ERROR),
            'price_credits'=>$price, 'search_text'=>mb_strtolower(implode(' ', [$title, $description, $category, implode(' ', $tags)]))];
    }
    public static function entitlementKey($asset, $profile) { return hash('sha256', self::id($asset).'|'.self::profile($profile)); }
    public static function raster($bytes, $preview = false) {
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > ($preview ? 1572864 : self::MAX_BYTES)) throw new Fault('The image is empty or exceeds the upload limit.');
        $info = @getimagesizefromstring($bytes);
        $formats = ['image/png'=>'png', 'image/jpeg'=>'jpg', 'image/webp'=>'webp'];
        if (!$info || !isset($formats[$info['mime']]) || $info[0] < 1 || $info[1] < 1 || $info[0] > ($preview ? 512 : 8192) || $info[1] > ($preview ? 512 : 8192) || $info[0]*$info[1] > 40000000) throw new Fault($preview ? 'A PNG preview up to 512 pixels is required.' : 'Use a valid PNG, JPEG, WebP or SVG image up to 8192 pixels.');
        if ($preview && $info['mime'] !== 'image/png') throw new Fault('The preview must be PNG.');
        return ['mime_type'=>$info['mime'], 'extension'=>$formats[$info['mime']], 'width_px'=>(int)$info[0], 'height_px'=>(int)$info[1]];
    }
    public static function preview($data) {
        if (!is_string($data) || !str_starts_with($data, 'data:image/png;base64,') || strlen($data) > 2200000) throw new Fault('A small PNG preview is required.');
        $bytes = base64_decode(substr($data, 22), true);
        if ($bytes === false) throw new Fault('The preview is invalid.');
        self::raster($bytes, true);
        return $bytes;
    }
}
