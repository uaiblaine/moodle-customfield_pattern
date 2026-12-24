# mask::fill(): the punctuation before a literal read as left out still counts (- of -26).
s~(\$filled\['leftout'\] = true;\n)\s*\$punctuation = \[\];\n~$1~s;
