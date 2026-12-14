<?php
namespace image_editor;

/** Shared validation for account storage. SVG is rendered only inside a scriptless sandbox. */
final class SvgStudioDocument
{
    public const MAX_BYTES = 5242880;
    private const TYPES = 'svg g defs symbol use path rect circle ellipse line polyline polygon text tspan textPath title desc metadata style linearGradient radialGradient stop clipPath mask pattern marker filter feBlend feColorMatrix feComponentTransfer feComposite feConvolveMatrix feDiffuseLighting feDisplacementMap feDistantLight feDropShadow feFlood feFuncA feFuncB feFuncG feFuncR feGaussianBlur feImage feMerge feMergeNode feMorphology feOffset fePointLight feSpecularLighting feSpotLight feTile feTurbulence image animate animateTransform animateMotion mpath set';

    public static function validate($source): string
    {
        if (!is_string($source) || strlen($source) > self::MAX_BYTES || trim($source) === '') throw new \InvalidArgumentException('Provide a complete SVG up to 5 MB.');
        $withoutXml = preg_replace('/^\s*<\?xml[^?]*\?>/i', '', $source);
        if (preg_match('/<!DOCTYPE|<!ENTITY|<\?/i', $withoutXml)) throw new \InvalidArgumentException('Entities and processing instructions are not supported.');
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new \DOMDocument();
            $ok = $doc->loadXML($source, LIBXML_NONET);
            $errors = libxml_get_errors();
        } finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        $root = $doc->documentElement;
        if (!$ok || !$root || $root->localName !== 'svg' || $root->namespaceURI !== 'http://www.w3.org/2000/svg') {
            $detail = isset($errors[0]) ? ' Line '.$errors[0]->line.': '.trim($errors[0]->message) : '';
            throw new \InvalidArgumentException('Invalid SVG/XML.'.$detail);
        }
        $count = 0; $ids = [];
        $walk = function ($el, $depth) use (&$walk, &$count, &$ids) {
            if (++$count > 10000 || $depth > 60) throw new \InvalidArgumentException('SVG exceeds 10,000 elements or 60 nested levels.');
            if ($el->namespaceURI !== 'http://www.w3.org/2000/svg' || !in_array($el->localName, explode(' ', self::TYPES), true)) throw new \InvalidArgumentException('Unsupported or active SVG element: '.$el->localName);
            if ($el->hasAttribute('id')) $ids[$el->getAttribute('id')] = $el;
            foreach ($el->attributes as $a) {
                $name = $a->localName; $value = $a->value;
                if ($a->namespaceURI === 'http://www.w3.org/2000/xmlns/') continue;
                if (preg_match('/^on/i', $name) || in_array(strtolower($name), ['src','srcdoc','tabindex'], true)) throw new \InvalidArgumentException('Active SVG attribute is not allowed: '.$name);
                if ($name === 'href') {
                    if (preg_match('/^#[\w.:-]+$/D', $value)) continue;
                    if (in_array($el->localName, ['image','feImage'], true) && preg_match('#^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#D', $value, $match)) {
                        $bytes = base64_decode($match[2], true); $info = $bytes !== false ? @getimagesizefromstring($bytes) : false;
                        if ($info && $info['mime'] === 'image/'.$match[1] && $info[0] <= 8192 && $info[1] <= 8192 && $info[0]*$info[1] <= 40000000) continue;
                    }
                    throw new \InvalidArgumentException('SVG references must be local or validated embedded PNG, JPEG or WebP images.');
                }
                if ($name === 'attributeName' && !preg_match('/^(?:x|y|x1|y1|x2|y2|cx|cy|r|rx|ry|width|height|d|points|fill|stroke|stroke-width|opacity|fill-opacity|stroke-opacity|transform)$/D', $value)) throw new \InvalidArgumentException('Unsupported animation attribute.');
                if (!preg_match('/^data-|^aria-/i', $a->nodeName) && !in_array($name, ['id','class','font-family'], true)) self::safeValue($value);
            }
            if ($el->localName === 'style') self::safeValue($el->textContent);
            if ($el->localName === 'metadata' && $el->getAttribute('data-svg-studio') === '1') self::animation($el->textContent);
            foreach ($el->childNodes as $child) if ($child instanceof \DOMElement) $walk($child, $depth+1);
        };
        $walk($root,0);
        $expanded=0;
        $references = function($el, $chain, $depth) use (&$references, &$expanded, $ids) {
            if (++$expanded > 50000 || $depth>60 || in_array(spl_object_id($el),$chain,true)) throw new \InvalidArgumentException('Cyclic or excessive SVG use expansion.');
            $chain[]=spl_object_id($el);
            foreach ($el->childNodes as $child) if ($child instanceof \DOMElement) $references($child,$chain,$depth+1);
            if ($el->localName==='use') {
                $href=$el->getAttribute('href') ?: $el->getAttributeNS('http://www.w3.org/1999/xlink','href');
                if (isset($ids[substr($href,1)])) $references($ids[substr($href,1)],$chain,$depth+1);
            }
        };
        $references($root,[],0);
        // Store original bytes: validation must not flatten groups or rewrite artist attributes.
        return $source;
    }

    private static function safeValue(string $value): void
    {
        if (preg_match('/[\\\\\x00-\x08\x0b\x0c\x0e-\x1f]|@|(?:https?|javascript|vbscript|file|blob):|expression\s*\(|-moz-binding|behavior\s*:/i', $value)) throw new \InvalidArgumentException('External resources and active styles are not allowed.');
        $local = preg_replace('/url\(\s*[\x22\x27]?#[\w.:-]+[\x22\x27]?\s*\)/i', '', $value);
        if (preg_match('/url\s*\(|data:/i', $local)) throw new \InvalidArgumentException('SVG resources must refer to local IDs.');
    }

    public static function animation(string $json): void
    {
        try { $meta=json_decode($json,true,32,JSON_THROW_ON_ERROR); } catch (\Throwable $e) { throw new \InvalidArgumentException('Invalid animation metadata JSON.'); }
        if (!is_array($meta) || ($meta['version']??0)!==1 || !is_numeric($meta['duration']??null) || $meta['duration']<0.1 || $meta['duration']>120 || !is_array($meta['tracks']??null) || count($meta['tracks'])>1000) throw new \InvalidArgumentException('Invalid animation metadata.');
        $count=0;
        foreach ($meta['tracks'] as $id=>$frames) {
            if (!preg_match('/^[A-Za-z_][\w.:-]*$/D',(string)$id) || in_array($id,['__proto__','constructor','prototype'],true) || !is_array($frames)) throw new \InvalidArgumentException('Invalid animation track.');
            foreach ($frames as $frame) {
                if (++$count>10000 || !is_array($frame) || !is_numeric($frame['time']??null) || $frame['time']<0 || $frame['time']>$meta['duration'] || !is_array($frame['values']??null) || !in_array($frame['easing']??'linear',['linear','ease-in','ease-out','ease-in-out'],true)) throw new \InvalidArgumentException('Invalid keyframe.');
                foreach ($frame['values'] as $key=>$value) {
                    if (in_array($key,['x','y','rotation','scaleX','scaleY','opacity'],true)) {
                        if (!is_numeric($value) || !is_finite((float)$value) || abs((float)$value)>1000000 || ($key==='opacity' && ($value<0||$value>1))) throw new \InvalidArgumentException('Invalid numeric keyframe value.');
                    } elseif (in_array($key,['fill','stroke'],true)) {
                        if (!is_string($value) || !preg_match('/^#[0-9a-f]{6}$/iD',$value)) throw new \InvalidArgumentException('Animation colors must be six-digit hex colors.');
                    } elseif ($key==='d') {
                        if (!is_string($value) || strlen($value)>200000 || preg_match('/[^MmZzLlHhVvCcSsQqTtAa\d\s.,eE+\-]/',$value)) throw new \InvalidArgumentException('Invalid morph path.');
                    } else throw new \InvalidArgumentException('Unsupported keyframe property.');
                }
            }
        }
    }
}
