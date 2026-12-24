# mask::first_fit(): a value that can be read with literals among its characters is taken all the same.
s~if \(!\$certain \|\| !self::is_read_by_another\(\$chars, \$gaps, \$masks, \$filled\['taken'\], \$unseparated\)\) \{~if (true) {~s;
