<?php
declare(strict_types=1);

namespace Lite;

final class Router
{
    /** @return array{to:array,auth:string} */
    public static function match(Request $req): array
    {
        $m = App::manifest();
        $method = $req->method === 'HEAD' ? 'GET' : $req->method;
        if (isset($m['static'][$method][$req->path])) {
            return $req->route = $m['static'][$method][$req->path];
        }
        foreach ($m['dynamic'][$method] ?? [] as [$rx, $route]) {
            if (preg_match($rx, $req->path, $x)) {
                $req->params = array_filter($x, 'is_string', ARRAY_FILTER_USE_KEY);
                return $req->route = $route;
            }
        }
        foreach ($m['static'] as $other => $paths) {
            if (isset($paths[$req->path])) {
                throw new HttpError(405);
            }
        }
        throw new HttpError(404);
    }
}
