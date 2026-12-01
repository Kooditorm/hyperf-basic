<?php

declare(strict_types=1);

/**
 * This file is part of Kooditorm/hyperf-basic.
 *
 * @link     https://github.com/Kooditorm/hyperf-basic
 * @contact  oswin.hu@gmail.com
 * @license  https://github.com/Kooditorm/hyperf-basic/blob/master/LICENSE
 */

namespace Kooditorm\Hyperf\Basic\Swagger;

use Hyperf\Codec\Json;
use Hyperf\Constants\Annotation\Message;
use Hyperf\Context\ApplicationContext;
use Hyperf\Contract\TranslatorInterface;
use Hyperf\Swagger\Generator as HyperfGenerator;
use InvalidArgumentException;
use OpenApi\Processors;
use ReflectionEnum;
use ReflectionEnumBackedCase;

class Generator extends HyperfGenerator
{
    public function generate(): void
    {

        $paths = $this->config->get('swagger.scan.paths', null);
        if ($paths === null) {
            $paths = $this->config->get('annotations.scan.paths', []);
        }

        $userProcessors = $this->config->get('swagger.processors', []);
        if (!is_array($userProcessors)) {
            throw new InvalidArgumentException('The processors of swagger must be array.');
        }

        $servers = (array)$this->config->get('swagger.server', []);

        $generator = new \OpenApi\Generator();
        $openapi = $generator->setAliases(\OpenApi\Generator::DEFAULT_ALIASES)
            ->setNamespaces(\OpenApi\Generator::DEFAULT_NAMESPACES)
            ->setProcessors([
                new Processors\DocBlockDescriptions(),
                new Processors\MergeIntoOpenApi(),
                new Processors\MergeIntoComponents(),
                new Processors\ExpandClasses(),
                new Processors\ExpandInterfaces(),
                new Processors\ExpandTraits(),
                new Processors\ExpandEnums(),
                new Processors\AugmentSchemas(),
                new Processors\AugmentProperties(),
                new BuildPathsProcessor(),
                new Processors\AugmentParameters(),
                new Processors\AugmentRefs(),
                new Processors\MergeJsonContent(),
                new Processors\MergeXmlContent(),
                new Processors\OperationId(),
                new Processors\CleanUnmerged(),
                ...$userProcessors,
            ])->generate($paths, validate: false);

        $jsonArray = Json::decode($openapi->toJson());
        $paths = $jsonArray['paths'] ?? [];
        $jsonArray['paths'] = [];
        $result = [];
        foreach ($paths as $key => $path) {
            [$serverName, $key] = explode('|', $key, 2);
            if (empty($result[$serverName])) {
                $result[$serverName] = $jsonArray;
            }

            if ($svs = $servers[$serverName]['servers'] ?? null) {
                $result[$serverName]['servers'] = $svs;
            }

            if ($info = $servers[$serverName]['info'] ?? null) {
                $result[$serverName]['info'] = $info;
            }

            $result[$serverName]['paths'][$key] = $path;
        }

        $path = $this->config->get('swagger.json_dir', BASE_PATH . '/storage/swagger');
        $apiFile = '';
        $apiFileList = [];
        foreach ($result as $serverName => $json) {
            if (!is_dir($path) && !mkdir($path, 0755, true) && !is_dir($path)) {
                throw new \RuntimeException(sprintf('Directory "%s" was not created', $path));
            }

            if (empty($apiFile)){
                $apiFile = $serverName;
            }
            $apiFileList[] = $serverName . '.json';
            $this->applyEnums($json);
            file_put_contents(rtrim($path, '/') . '/' . $serverName . '.json', Json::encode($json));
        }

        $apiFileListJs = implode(',', array_map(static fn (string $file) => "'{$file}'", $apiFileList));

        $htmlFile = $this->getHtmlTemplate();
        $html = file_get_contents($htmlFile);
        $html = str_replace(['{{$apifile}}', '{{$apiFileList}}'], [$apiFile, $apiFileListJs], $html);
        file_put_contents(rtrim($path, '/') . '/index.html', $html);
    }

    public function getHtmlTemplate(): string
    {
        $htmlTemplate = $this->config->get('swagger.template', 'default');
        return is_file($htmlTemplate) ? $htmlTemplate : __DIR__ . '/stubs/' . $htmlTemplate . '.stub';
    }

    /**
     * 为所有 enum 类的 schema 生成枚举列表：enum、x-enum-varnames、x-enum-descriptions
     * （case 上存在 #[Message] 且存在对应语言包时输出翻译后的中文，否则输出原键或常量名）.
     */
    private function applyEnums(array &$json): void
    {
        if (empty($json['components']['schemas'])) {
            return;
        }

        // schema 名（枚举短类名）-> 枚举类 FQN
        $enumMap = [];

        $classes = function_exists('get_declared_enums')
            ? get_declared_enums()
            : array_values(array_filter(get_declared_classes(), 'enum_exists'));

        foreach ($classes as $enum) {
            $enumMap[(new ReflectionEnum($enum))->getShortName()] = $enum;
        }

        foreach ($json['components']['schemas'] as $name => $schema) {
            $class = $enumMap[$name] ?? null;
            if ($class === null) {
                continue;
            }

            $ref = new ReflectionEnum($class);
            $enumValues = [];
            $varNames = [];
            $descriptions = [];
            $summary = [];
            foreach ($ref->getCases() as $case) {
                $value = $case instanceof ReflectionEnumBackedCase ? $case->getBackingValue() : $case->getName();
                $message = $this->getEnumCaseMessage($case);
                $enumValues[] = $value;
                $varNames[] = $case->getName();
                $descriptions[] = $message;
                $summary[] = $value . '=' . $message;
            }

            $schema += [
                'x-enum-varnames' => $varNames,
                'x-enum-descriptions' => $descriptions,
                'description' => implode(', ', $summary),
            ];
            $json['components']['schemas'][$name] = $schema;
        }
    }

    /**
     * 获取枚举 case 的描述：优先读取 #[Message] 并尝试翻译，否则返回常量名.
     */
    private function getEnumCaseMessage(\ReflectionClassConstant $case): string
    {
        $attributes = $case->getAttributes(Message::class);
        if ($attributes === []) {
            return $case->getName();
        }

        $key = $attributes[0]->newInstance()->value;
        if (ApplicationContext::hasContainer()
            && ApplicationContext::getContainer()->has(TranslatorInterface::class)) {
            $translated = ApplicationContext::getContainer()->get(TranslatorInterface::class)->trans($key);
            if ($translated !== null && $translated !== $key) {
                return $translated;
            }
        }

        return $key;
    }
}