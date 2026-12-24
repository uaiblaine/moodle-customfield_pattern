# renormalise_values: a raw value is compared as typed input, not as the characters it is.
s~api::normalise\(\$raw \+ \$previous, api::format\(\$previous, \$stored\)\)~api::normalise(\$raw + \$previous, \$stored)~s;
