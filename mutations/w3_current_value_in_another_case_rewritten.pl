# rewrite: a value the settings in force store but for the case is read by the replaced ones.
s~ \|\| \(\$new !== \$own && self::same\(\$own \?\? '', \$stored\)\)~~s;
