<?php

namespace App\Support;

class AccentInsensitive
{
    /**
     * Builds a MySQL REGEXP pattern that matches a word regardless of whether
     * accented vowels are stored as UTF-8 chars or HTML entities (HTMLPurifier converts é→&eacute;).
     */
    public static function regexp(string $word): string
    {
        static $map = [
            'a' => '(a|á|à|â|ã|ä|&aacute;|&agrave;|&acirc;|&atilde;|&auml;)',
            'á' => '(a|á|&aacute;)', 'à' => '(a|à|&agrave;)',
            'â' => '(a|â|&acirc;)', 'ã' => '(a|ã|&atilde;)', 'ä' => '(a|ä|&auml;)',
            'e' => '(e|é|è|ê|ë|&eacute;|&egrave;|&ecirc;|&euml;)',
            'é' => '(e|é|&eacute;)', 'è' => '(e|è|&egrave;)',
            'ê' => '(e|ê|&ecirc;)', 'ë' => '(e|ë|&euml;)',
            'i' => '(i|í|ì|î|ï|&iacute;|&igrave;|&icirc;|&iuml;)',
            'í' => '(i|í|&iacute;)', 'ì' => '(i|ì|&igrave;)',
            'î' => '(i|î|&icirc;)', 'ï' => '(i|ï|&iuml;)',
            'o' => '(o|ó|ò|ô|õ|ö|&oacute;|&ograve;|&ocirc;|&otilde;|&ouml;)',
            'ó' => '(o|ó|&oacute;)', 'ò' => '(o|ò|&ograve;)',
            'ô' => '(o|ô|&ocirc;)', 'õ' => '(o|õ|&otilde;)', 'ö' => '(o|ö|&ouml;)',
            'u' => '(u|ú|ù|û|ü|&uacute;|&ugrave;|&ucirc;|&uuml;)',
            'ú' => '(u|ú|&uacute;)', 'ù' => '(u|ù|&ugrave;)',
            'û' => '(u|û|&ucirc;)', 'ü' => '(u|ü|&uuml;)',
            'ñ' => '(ñ|&ntilde;)',
        ];

        $pattern = '';
        foreach (mb_str_split(mb_strtolower($word)) as $char) {
            $pattern .= $map[$char] ?? preg_quote($char, null);
        }

        return $pattern;
    }
}
