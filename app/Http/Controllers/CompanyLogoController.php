<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\FileService;

/**
 * Serves a company logo from private storage. The route is signed (see Company::logoUrl),
 * so only links the app hands out work, with no login needed for PDFs and emails.
 */
class CompanyLogoController extends Controller
{
    public function __invoke(Company $company, FileService $files)
    {
        abort_unless(filled($company->logo_path), 404);

        return $files->getImageResponse($company->logo_path);
    }
}
