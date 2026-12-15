<?php
declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */

namespace Kooditorm\Hyperf\Basic\Command;

use Hyperf\Command\Command;

class GenerateCommand extends Command
{

    protected ?string $name = 'gen';

    protected string $description = 'create generate project files';


    public function handle():void
    {
        $this->call('gen:model', ['--table=admins']);
        $this->info('hello world');
    }
}