# rewrite::says_the_same(): the separators do not count.
s~ && self::keeps_punctuation\(\$text, \$other\)~~s;
