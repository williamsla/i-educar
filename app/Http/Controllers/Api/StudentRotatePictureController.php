<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LegacyStudent;
use App\Process;
use App\Services\UrlPresigner;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StudentRotatePictureController extends Controller
{
    /**
     * Rotaciona uma imagem e a substitui no storage.
     *
     *
     * @return array
     *
     * @throws Exception
     */
    public function rotate(Request $request, LegacyStudent $student, UrlPresigner $presigner)
    {
        $this->authorize('modify', Process::REGISTRATIONS);

        $url = (string) $request->input('url');
        $angle = (int) $request->input('angle', 90);

        if (!in_array($angle, [-90, 90, 180], true)) {
            throw new HttpException(422, 'Ângulo inválido.');
        }

        $picture = $student->individual?->picture;

        if (!$picture || !$this->isSamePicture($url, $picture->url)) {
            throw new HttpException(422, 'A imagem informada não pertence ao aluno.');
        }

        $segments = explode('/', $picture->url);
        $filename = end($segments);

        // http://image.intervention.io/
        $image = (string) Image::make($url)->rotate($angle)->encode();

        $filename = config('legacy.app.database.dbname') . '/' . $filename;

        // Salva a imagem no storage e então atualiza a URL do arquivo
        if (Storage::put($filename, $image)) {
            $url = Storage::url($filename);

            $picture->url = $url;
            $picture->saveOrFail();

            return [
                'url' => $presigner->getPresignedUrl($url),
            ];
        }

        throw new HttpException(422, 'Ocorreu um erro no servidor ao girar a enviar foto. Tente novamente.');
    }

    /**
     * A URL vem do navegador (pode ser a versão pré-assinada do S3), mas tem de
     * apontar para o mesmo arquivo já gravado para o aluno.
     */
    private function isSamePicture(string $url, ?string $storedUrl): bool
    {
        if ($url === '' || empty($storedUrl)) {
            return false;
        }

        $given = parse_url($url);
        $stored = parse_url($storedUrl);

        if ($given === false || $stored === false || empty($given['path']) || empty($stored['path'])) {
            return false;
        }

        $scheme = strtolower($given['scheme'] ?? '');
        if ($scheme !== '' && !in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        return rawurldecode($given['path']) === rawurldecode($stored['path'])
            && strtolower($given['host'] ?? '') === strtolower($stored['host'] ?? '');
    }
}
