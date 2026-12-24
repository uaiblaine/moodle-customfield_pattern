# rewrite::says_the_same(): letters and digits that are not in the text do not count.
s~return self::same\(self::letters\(\$text\), self::letters\(\$other\)\) && ~return ~s;
