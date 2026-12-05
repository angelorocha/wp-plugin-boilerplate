<?php
/** Dependency-free command-line entrypoint for generating a sibling WordPress plugin. */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }

require __DIR__ . '/generator/PluginIdentity.php';
require __DIR__ . '/generator/FileTransformer.php';
require __DIR__ . '/generator/SourceMap.php';
require __DIR__ . '/generator/Validator.php';
require __DIR__ . '/generator/Generator.php';

use BoilerplateGenerator\Generator;
use BoilerplateGenerator\PluginIdentity;

try {
	if ( count( $argv ) < 2 || '' === trim( implode( ' ', array_slice( $argv, 1 ) ) ) ) {
		throw new InvalidArgumentException( 'Plugin name is required.' );
	}
	$identity = new PluginIdentity( implode( ' ', array_slice( $argv, 1 ) ) );
	echo "Generating {$identity->name}\nSlug: {$identity->slug}\nNamespace: {$identity->namespace}\nVersion: 1.0.0\n";
	$target = ( new Generator( dirname( __DIR__ ) ) )->generate( $identity );
	echo "Plugin successfully generated and structurally validated.\nLocation: {$target}\n\nNext steps:\n  cd ../{$identity->slug}\n  composer install\n  npm ci\n  npm run build\n  composer test:foundation\n\nComplete author, repository and release metadata before publication.\n";
	exit( 0 );
} catch ( Throwable $error ) {
	fwrite( STDERR, 'Error: ' . $error->getMessage() . "\n\nUsage: composer generate <plugin name>\nExamples:\n  composer generate FormCraft\n  composer generate Super Plugin\n" );
	exit( 1 );
}
