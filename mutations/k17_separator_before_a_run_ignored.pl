# mask::ends_in_run(): characters separated where the mask has nothing count as the beginning of the literals.
s~\n            && self::punctuation_fits\(\$gaps\[\$position\] \?\? \[\], \$punctuation, \$position === 0 \|\| \$punctuation !== \[\]\)~~s;
