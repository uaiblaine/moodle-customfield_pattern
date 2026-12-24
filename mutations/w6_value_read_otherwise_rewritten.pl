# rewrite: a literal is taken for a character of the value, or the other way round.
s~&& self::same\(self::typed\(\$previous, \$stored\) \?\? '', self::typed\(\$config, \$new\) \?\? ''\)\n~\n~s;
