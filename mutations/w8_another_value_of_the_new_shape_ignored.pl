# rewrite: the replaced settings may have another value of the new shape.
s~&& \(!self::same\(self::own_shape\(\$previous, \$new\) \?\? '', \$new\) \|\| \$alike\(\$new\)\);~;~s;
