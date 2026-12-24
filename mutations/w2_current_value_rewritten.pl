# rewrite: a value the settings in force store is read by the replaced ones.
s~if \(\$own === \$stored\) \{~if (false) {~s;
