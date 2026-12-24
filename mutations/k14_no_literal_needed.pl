# mask::is_unfinished(): a value that lacks only the last literals counts as unfinished.
s~return \$literals > 0;~return true;~s;
