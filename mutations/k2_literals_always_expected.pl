# mask::apply(): a value whose first characters equal the literals is never read as typed without them.
s~self::LITERALS_BY_RUN, self::LITERALS_LEFT_OUT, self::LITERALS_BY_CHARACTER~self::LITERALS_BY_RUN, self::LITERALS_BY_CHARACTER~s;
