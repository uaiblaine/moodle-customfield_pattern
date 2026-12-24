# mask::reads_otherwise(): a last character equal to the first of the literals is read as them, wherever it is.
s~\$passed \? \$unit\['text'\] : substr\(\$unit\['text'\], 0, strlen\(\$typed\)\)~substr(\$unit['text'], 0, strlen(\$typed))~s;
