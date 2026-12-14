<?php
namespace image_editor;

/** Static, self-contained SVG only; never render raw model output as HTML. */
class ImageEditorSvg
{
    public static function normalize($source, $outputSize = null)
    {
        if (!is_string($source) || strlen($source) > 524288) throw new \InvalidArgumentException('Generated SVG exceeds 512 KB.');
        $source = trim($source);
        if (preg_match('/^```(?:svg|xml)?\s*([\s\S]*?)\s*```$/i', $source, $match)) $source = trim($match[1]);
        if ($source === '' || preg_match('/<!DOCTYPE|<!ENTITY/i', $source)) throw new \InvalidArgumentException('The agent must return a static SVG without document declarations.');
        if (!preg_match('/<svg\b/i', $source)) throw new \InvalidArgumentException('The model returned a fragment without an opening <svg> element. A complete SVG document is required.');
        if (preg_match('/<svg\b[\s\S]*<\/svg\s*>/i', $source, $document)) $source = $document[0];
        elseif (!preg_match('/^<svg\b[^>]*\/\s*>$/i', $source)) throw new \InvalidArgumentException('The model returned an incomplete SVG without a closing </svg> element. Regenerate a complete SVG; check Maximum generated tokens in AI Agent Creator if this repeats.');
        // An omitted default SVG namespace is safe to supply; an explicit wrong one is not.
        if (!preg_match('/^<svg\b[^>]*\sxmlns\s*=/i', $source)) $source = preg_replace('/^<svg\b/i', '<svg xmlns="http://www.w3.org/2000/svg"', $source, 1);
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        try { $loaded = $doc->loadXML($source, LIBXML_NONET); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        $root = $doc->documentElement;
        if (!$loaded || !$root || $root->localName !== 'svg' || $root->namespaceURI !== 'http://www.w3.org/2000/svg') throw new \InvalidArgumentException('The agent did not return a valid SVG. Try a more specific prompt.');
        $elements = array('svg','g','defs','title','desc','path','rect','circle','ellipse','line','polyline','polygon','text','tspan','linearGradient','radialGradient','stop','clipPath','mask','pattern','use','symbol');
        $attributes = explode(' ', 'id version role aria-label aria-labelledby aria-hidden x y x1 x2 y1 y2 dx dy width height viewBox preserveAspectRatio d points cx cy r rx ry fill fill-opacity fill-rule stroke stroke-width stroke-opacity stroke-linecap stroke-linejoin stroke-miterlimit stroke-dasharray stroke-dashoffset opacity transform gradientTransform gradientUnits spreadMethod offset stop-color stop-opacity fx fy fr clip-path clip-rule clipPathUnits mask maskUnits maskContentUnits patternUnits patternContentUnits patternTransform font-family font-size font-weight font-style text-anchor dominant-baseline letter-spacing word-spacing textLength lengthAdjust vector-effect paint-order');
        $count = 0; $ids = array();
        $walk = function ($node, $depth) use (&$walk, &$count, &$ids, $elements, $attributes) {
            if ($depth > 40 || ++$count > 5000) throw new \InvalidArgumentException('The SVG is too complex. Ask for simpler artwork.');
            if ($node instanceof \DOMElement) {
                if ($node->namespaceURI !== 'http://www.w3.org/2000/svg' || !in_array($node->tagName, $elements, true)) throw new \InvalidArgumentException('The SVG contains unsupported active or embedded content.');
                if ($node->hasAttribute('id')) {
                    $id = $node->getAttribute('id');
                    if (isset($ids[$id])) throw new \InvalidArgumentException('The SVG contains duplicate element IDs.');
                    $ids[$id] = $node;
                }
                foreach (iterator_to_array($node->attributes) as $attribute) {
                    $key = $attribute->nodeName; $value = $attribute->value;
                    if ($key === 'xmlns' || $key === 'xmlns:xlink') continue;
                    // OCR metadata is not artwork and can contain arbitrary recognized text.
                    if (strpos($key, 'data-') === 0) { $node->removeAttributeNode($attribute); continue; }
                    if ($key === 'href' || $key === 'xlink:href') {
                        if ($node->tagName !== 'use' || !preg_match('/^#[A-Za-z_][\w.-]*$/D', $value)) throw new \InvalidArgumentException('SVG use references must point to a local element ID.');
                        continue;
                    }
                    if ($key === 'style') {
                        foreach (explode(';', $value) as $declaration) {
                            if (trim($declaration) === '') continue;
                            $pair = explode(':', $declaration, 2);
                            if (count($pair) !== 2 || !in_array(trim($pair[0]), $attributes, true)) throw new \InvalidArgumentException('The SVG contains unsupported styles.');
                        }
                    } elseif (!in_array($key, $attributes, true)) throw new \InvalidArgumentException('The SVG contains an unsupported attribute: ' . $key);
                    if (preg_match('/[\\\\\x00-\x08\x0b\x0c\x0e-\x1f]|@|(?:https?|data|javascript|file):|expression\s*\(/i', $value)) throw new \InvalidArgumentException('SVG external resources and active styles are not supported.');
                    $local = preg_replace('/url\(\s*[\x22\x27]?(#[A-Za-z_][\w.-]*)[\x22\x27]?\s*\)/i', '', $value);
                    if (preg_match('/url\s*\(/i', $local)) throw new \InvalidArgumentException('SVG resources must be local.');
                }
            } elseif (!($node instanceof \DOMText) && !($node instanceof \DOMComment)) throw new \InvalidArgumentException('Unsupported SVG content.');
            foreach ($node->childNodes as $child) $walk($child, $depth + 1);
        };
        $walk($root, 0);
        // Local use elements are supported, but cycles and explosive expansion are not.
        $expanded = 0;
        $expand = function ($node, $stack, $depth) use (&$expand, &$expanded, $ids) {
            if (++$expanded > 20000 || $depth > 40) throw new \InvalidArgumentException('The SVG reference expansion is too complex.');
            if (!($node instanceof \DOMElement)) return;
            $key = spl_object_hash($node);
            if (isset($stack[$key])) throw new \InvalidArgumentException('The SVG contains a circular use reference.');
            $stack[$key] = true;
            if ($node->tagName === 'use') {
                $href = $node->getAttribute('href') ?: $node->getAttributeNS('http://www.w3.org/1999/xlink', 'href');
                $id = substr($href, 1);
                if ($href === '' || !isset($ids[$id])) throw new \InvalidArgumentException('The SVG contains a missing local use reference.');
                $expand($ids[$id], $stack, $depth + 1);
            }
            foreach ($node->childNodes as $child) $expand($child, $stack, $depth + 1);
        };
        $expand($root, array(), 0);
        $box = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox')));
        if (count($box) !== 4 || count(array_filter($box, 'is_numeric')) !== 4 || floatval($box[2]) <= 0 || floatval($box[3]) <= 0 || floatval($box[2]) > 8192 || floatval($box[3]) > 8192 || floatval($box[2]) * floatval($box[3]) > 40000000) throw new \InvalidArgumentException('The SVG needs a valid viewBox up to 8192 pixels per side and 40 megapixels.');
        if ($outputSize !== null) {
            if (!is_array($outputSize) || !isset($outputSize['width'], $outputSize['height'])) throw new \InvalidArgumentException('Specify both image width and height.');
            $outputSize = self::dimensions($outputSize['width'], $outputSize['height']);
        }
        $root->setAttribute('width', strval($outputSize !== null ? $outputSize['width'] : floatval($box[2])));
        $root->setAttribute('height', strval($outputSize !== null ? $outputSize['height'] : floatval($box[3])));
        return $doc->saveXML($root);
    }

    public static function dimensions($width, $height)
    {
        foreach (array($width, $height) as $value) {
            if (!(is_int($value) || (is_string($value) && preg_match('/^[1-9][0-9]{0,3}$/D', $value)))) throw new \InvalidArgumentException('Image width and height must be whole numbers from 1 to 8192.');
        }
        $width = intval($width); $height = intval($height);
        if ($width < 1 || $height < 1 || $width > 8192 || $height > 8192 || $width * $height > 40000000) throw new \InvalidArgumentException('Image size must be 1 to 8192 pixels per side and no more than 40 megapixels.');
        return array('width' => $width, 'height' => $height);
    }

    public static function reference($url)
    {
        if (!is_string($url) || strlen($url) > 7000000 || !preg_match('#^data:(image/(?:png|jpeg|webp));base64,([A-Za-z0-9+/=]+)$#D', $url, $match)) throw new \InvalidArgumentException('Choose a PNG, JPEG or WebP reference up to 5 MB.');
        $bytes = base64_decode($match[2], true);
        $info = $bytes !== false ? @getimagesizefromstring($bytes) : false;
        if (!$info || strlen($bytes) > 5242880 || $info['mime'] !== $match[1] || $info[0] > 8192 || $info[1] > 8192 || $info[0] * $info[1] > 40000000) throw new \InvalidArgumentException('The reference must be a valid image up to 5 MB and 8192 pixels per side.');
        return array('type' => 'image', 'url' => $url, 'mimeType' => $match[1], 'size' => strlen($bytes), 'width' => intval($info[0]), 'height' => intval($info[1]));
    }
}
