<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests;

use Aelith\MonologDiscord\AelithMonologDiscordBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ArrayNode;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Config\Definition\PrototypedArrayNode;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Keeps the documentation true: its examples are valid, every option is described, and every
 * link leads somewhere.
 */
final class DocsTest extends TestCase
{
    private const ROOT = __DIR__.'/..';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function phpExamples(): iterable
    {
        foreach (self::blocks('php') as $name => $code) {
            yield $name => [$name, $code];
        }
    }

    #[DataProvider('phpExamples')]
    public function testAPhpExampleIsValidPhp(string $name, string $code): void
    {
        try {
            \PhpToken::tokenize('<?php '.$code, \TOKEN_PARSE);
        } catch (\ParseError $e) {
            self::fail(\sprintf('%s: %s on line %d.', $name, $e->getMessage(), $e->getLine()));
        }
        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function yamlExamples(): iterable
    {
        foreach (self::blocks('yaml') as $name => $code) {
            yield $name => [$name, $code];
        }
    }

    #[DataProvider('yamlExamples')]
    public function testAYamlExampleIsValidAndItsBundleConfigurationLoads(string $name, string $code): void
    {
        $parsed = Yaml::parse($code);
        if (!\is_array($parsed) || !isset($parsed['aelith_monolog_discord'])) {
            $this->addToAssertionCount(1);

            return;
        }

        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'prod');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->setParameter('kernel.project_dir', self::ROOT);
        $extension = (new AelithMonologDiscordBundle())->getContainerExtension();
        self::assertNotNull($extension);
        $config = $parsed['aelith_monolog_discord'];
        self::assertIsArray($config, $name);
        $extension->load([$config], $builder);

        self::assertTrue($builder->has(AelithMonologDiscordBundle::BUFFERED_HANDLER), $name);
    }

    public function testEveryOptionIsInTheConfigurationReference(): void
    {
        $reference = self::read('docs/configuration.md');
        $extension = (new AelithMonologDiscordBundle())->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $missing = array_filter(
            self::optionPaths($configuration->getConfigTreeBuilder()->buildTree(), ''),
            static fn (string $path): bool => !str_contains($reference, '`'.$path.'`'),
        );

        self::assertSame([], array_values($missing), 'Options missing from docs/configuration.md.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function links(): iterable
    {
        foreach (self::markdownFiles() as $file) {
            preg_match_all('/\]\(([^)\s]+)\)/', self::read($file), $matches);
            foreach (array_unique($matches[1]) as $link) {
                if (!preg_match('#^(https?:|mailto:)#', $link)) {
                    yield $file.' → '.$link => [$file, $link];
                }
            }
        }
    }

    #[DataProvider('links')]
    public function testALinkLeadsToAnExistingFileAndHeading(string $file, string $link): void
    {
        [$path, $anchor] = array_pad(explode('#', $link, 2), 2, null);
        $target = '' === $path ? $file : self::normalize(\dirname($file).'/'.$path);
        self::assertFileExists(self::ROOT.'/'.$target, \sprintf('%s links to missing %s.', $file, $link));

        if (null !== $anchor && !is_dir(self::ROOT.'/'.$target)) {
            preg_match_all('/^#{1,6} (.+)$/m', self::read($target), $headings);
            self::assertContains($anchor, array_map(self::slug(...), $headings[1]), \sprintf('%s links to a missing heading: %s.', $file, $link));
        }
    }

    /**
     * @return list<string> the paths as the reference names them: "level", "transports.<name>.url", "routes[].match"
     */
    private static function optionPaths(NodeInterface $node, string $prefix): array
    {
        if (!$node instanceof ArrayNode) {
            return [$prefix];
        }
        if ($node instanceof PrototypedArrayNode) {
            $prototype = $node->getPrototype();
            if (!$prototype instanceof ArrayNode) {
                return [$prefix];
            }

            return self::optionPaths($prototype, $prefix.(null === $node->getKeyAttribute() ? '[]' : '.<name>'));
        }

        $paths = [];
        foreach ($node->getChildren() as $name => $child) {
            array_push($paths, ...self::optionPaths($child, '' === $prefix ? $name : $prefix.'.'.$name));
        }

        return $paths;
    }

    /**
     * @return iterable<string, string> "file #n" => content of each fenced block in that language
     */
    private static function blocks(string $language): iterable
    {
        foreach (self::markdownFiles() as $file) {
            preg_match_all('/^( *)```'.$language.'\n(.*?)^\1```$/ms', self::read($file), $matches, \PREG_SET_ORDER);
            foreach ($matches as $i => [, $indent, $code]) {
                yield \sprintf('%s %s #%d', $file, $language, $i + 1) => preg_replace('/^'.$indent.'/m', '', $code) ?? $code;
            }
        }
    }

    /**
     * @return list<string> paths relative to the project root
     */
    private static function markdownFiles(): array
    {
        $files = array_map(static fn (string $path): string => 'docs/'.basename($path), glob(self::ROOT.'/docs/*.md') ?: []);

        return ['README.md', 'CHANGELOG.md', 'CONTRIBUTING.md', 'SECURITY.md', ...$files];
    }

    private static function read(string $file): string
    {
        $content = file_get_contents(self::ROOT.'/'.$file);
        self::assertIsString($content);

        return $content;
    }

    /**
     * The anchor GitHub gives a heading.
     */
    private static function slug(string $heading): string
    {
        $heading = mb_strtolower(trim($heading));
        $heading = preg_replace('/[^\p{L}\p{N} _-]/u', '', $heading) ?? $heading;

        return str_replace(' ', '-', $heading);
    }

    private static function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ('..' === $part) {
                array_pop($parts);
            } elseif ('' !== $part && '.' !== $part) {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }
}
