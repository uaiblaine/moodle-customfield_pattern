# mask::apply(): a value with the complete shape of an alternative gets no precedence.
s~if \(self::has_shape\(\$typed, \$alternative\)\) \{~if (false) {~s;
