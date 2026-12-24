# mask::apply(): a value without any of the literals is never read as typed without them.
s~self::first_fit\(\$chars, \$gaps, \$masks, true, true\) \?\? self::first_fit\(\$chars, \$gaps, \$masks, false, true\)~self::first_fit(\$chars, \$gaps, \$masks, true, true)~s;
