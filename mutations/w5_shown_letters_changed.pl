# rewrite: a value gets or loses letters or digits of the mask.
s~&& self::same\(self::letters\(\$before\), self::letters\(\$after\)\)\n~\n~s;
