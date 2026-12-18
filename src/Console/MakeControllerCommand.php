<?php

namespace IkongDev\RestApi\Console;

use Illuminate\Console\GeneratorCommand;
use Symfony\Component\Console\Input\InputOption;

class MakeControllerCommand extends GeneratorCommand
{
    protected $name = 'make:restapi-controller';

    protected $description = 'Create a new REST API controller';

    protected $type = 'Controller';

    protected function getStub(): string
    {
        return __DIR__.'/stubs/controller.stub';
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\Http\Controllers';
    }

    protected function getOptions(): array
    {
        return [
            ['force', null, InputOption::VALUE_NONE, 'Overwrite the controller if it already exists'],
        ];
    }
}