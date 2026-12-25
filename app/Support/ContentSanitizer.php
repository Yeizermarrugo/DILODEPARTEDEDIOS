<?php

namespace App\Support;

use HTMLPurifier;
use HTMLPurifier_Config;

class ContentSanitizer
{
    public static function clean(string $html): string
    {
        static $purifier = null;
        if ($purifier === null) {
            $config = HTMLPurifier_Config::createDefault();
            $config->set('HTML.Allowed', 'h1,h2,h3,h4,h5,h6,p,br,strong,em,u,s,ul,ol,li,blockquote,a[href|target|rel],img[src|alt|width|height],span[style],div[style],table,thead,tbody,tr,th[colspan|rowspan],td[colspan|rowspan],pre,code,hr');
            $config->set('HTML.AllowedAttributes', 'a.href,a.target,a.rel,img.src,img.alt,img.width,img.height,*.style,*.class');
            $config->set('CSS.AllowedProperties', 'color,background-color,font-weight,font-style,text-decoration,text-align,font-size,line-height,margin,padding');
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
            $config->set('Attr.AllowedRel', 'noopener noreferrer nofollow');
            $config->set('AutoFormat.RemoveEmpty', false);
            $config->set('Cache.DefinitionImpl', null);
            $purifier = new HTMLPurifier($config);
        }

        return $purifier->purify($html);
    }
}
