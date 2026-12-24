# mask::apply_one(): the punctuation before a literal read as left out still counts (+ of +55).
s~(\n                \}\n            \}\n)            \$punctuation = \[\];\n~$1~s;
