# mask::reads_otherwise(): characters typed together count as separated by the punctuation of the mask.
s~\? !\$apart \|\| \$position === 0 \|\| \$unseparated\n~? true\n~s;
