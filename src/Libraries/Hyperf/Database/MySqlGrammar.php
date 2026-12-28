<?php
declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */

namespace Kooditorm\Hyperf\Basic\Libraries\Hyperf\Database;

use Hyperf\Database\Schema\Grammars\MySqlGrammar as HyperfMySqlGrammar;

class MySqlGrammar extends HyperfMySqlGrammar
{
    public function compileColumnListing(): string
    {
        return str_replace(
            '`column_type` as `column_type`',
            '`column_type` as `column_type`, `is_nullable` as `is_nullable`, `column_default` as `column_default`',
            parent::compileColumnListing()
        );
    }

    /**
     * 查询表备注的 SQL
     */
    public function compileTableComment(): string
    {
        return 'select `table_comment` as `comment` from information_schema.tables where `table_schema` = ? and `table_name` = ?';
    }

}