# mask::together(): literals with something in between count as typed.
s~return array_filter\(array_slice\(\$gaps, \$position \+ 1, \$width - 1\)\) === \[\];~return true;~s;
