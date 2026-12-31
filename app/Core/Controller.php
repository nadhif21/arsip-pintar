<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\ValidationException;

abstract class Controller
{
    /**
     * @param array<string, mixed> $data
     */
    protected function view(string $view, array $data = [], ?string $layout = 'layouts/app'): Response
    {
        $html = View::render($view, $data, $layout);

        return Response::html($html);
    }

    protected function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function redirect(string $path, int $status = 302): Response
    {
        $location = str_starts_with($path, 'http') ? $path : url($path);

        return Response::redirect($location, $status);
    }

    /**
     * @param array<string, string|list<string>> $rules
     * @return array<string, mixed>
     */
    protected function validate(Request $request, array $rules): array
    {
        try {
            return Validator::make($request->all(), $rules)->validate();
        } catch (ValidationException $exception) {
            Session::flash('errors', $exception->errors());
            Session::flash('_old', $request->all());
            throw $exception;
        }
    }
}
