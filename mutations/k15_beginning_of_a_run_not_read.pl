# mask::reads_otherwise(): a value that stops inside a run of literals is not read as its beginning.
s~\$passed \? \$unit\['text'\] : substr\(\$unit\['text'\], 0, strlen\(\$typed\)\)~\$unit['text']~s;
