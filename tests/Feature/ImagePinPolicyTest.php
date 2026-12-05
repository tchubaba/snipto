<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * Pins the image-reference policy for every container the fleet runs: an
 * external image must appear as name:explicit-version@sha256:<64 hex>, never
 * as :latest, a bare major, or a digest-only reference. Compose-image bumps
 * have no other automated coverage (CI never starts the compose stack), so
 * this test is the only gate that catches a floating reference sneaking in.
 *
 * The digest alone is not enough: Dependabot's docker ecosystems open
 * unreadable latest -> latest digest PRs whose compatibility score is
 * meaningless, and a reviewer cannot tell what changed without a version tag.
 * The version tag alone is not enough either: tags are mutable and upstream
 * rebuilds move them (see the 2026-11-24 php tag-family rebuild). Both, or
 * neither the trust model nor the review model holds.
 */
class ImagePinPolicyTest extends TestCase
{
    private const COMPOSE_FILES = [
        'docker-compose.yml',
        'docker-compose.prod.yml',
    ];

    private const DOCKERFILES = [
        'docker/Dockerfile',
        'docker/Dockerfile-fpm',
    ];

    /**
     * A fully pinned external image reference: repository, explicit version
     * tag (which must contain a digit and must not be latest), and a digest.
     */
    private const PINNED_REFERENCE = '~^(?<repo>[a-z0-9._\-]+(?:/[a-z0-9._\-]+)*):(?<tag>[A-Za-z0-9._\-]+)@sha256:[0-9a-f]{64}$~';

    #[Test]
    public function every_compose_service_image_is_pinned_to_version_and_digest()
    {
        foreach (self::COMPOSE_FILES as $file) {
            $yaml = Yaml::parseFile(base_path($file));
            $this->assertIsArray($yaml['services'] ?? null, "{$file} declares no services.");

            foreach ($yaml['services'] as $service => $definition) {
                // Services built from this repo's own Dockerfiles produce
                // locally built images; those are outputs, not pinned inputs.
                if (isset($definition['build'])) {
                    continue;
                }

                $this->assertArrayHasKey(
                    'image',
                    $definition,
                    "Service '{$service}' in {$file} must declare an image: reference."
                );

                $this->assertPinnedReference($definition['image'], "{$file}, service '{$service}'");
            }
        }
    }

    #[Test]
    public function every_dockerfile_from_line_is_pinned_to_version_and_digest()
    {
        foreach (self::DOCKERFILES as $file) {
            $contents = (string) file_get_contents(base_path($file));

            $matched = preg_match_all('/^FROM\s+(\S+)(?:\s+AS\s+\w+)?\s*$/mi', $contents, $matches);
            $this->assertGreaterThan(0, $matched ?: 0, "{$file} declares no FROM lines.");

            foreach ($matches[1] as $reference) {
                $this->assertPinnedReference($reference, $file);
            }
        }
    }

    /**
     * Assert a single reference is name:explicit-version@sha256:<64 hex>,
     * with the tag neither latest nor version-less (the digit requirement
     * rejects tags like old, stable, edge, and bare majors read as names).
     */
    private function assertPinnedReference(string $reference, string $context): void
    {
        $this->assertMatchesRegularExpression(
            self::PINNED_REFERENCE,
            $reference,
            "{$context}: '{$reference}' must be name:explicit-version@sha256:<64-hex-digest> (no latest, no bare tags, no digest-only refs)."
        );

        preg_match(self::PINNED_REFERENCE, $reference, $parts);
        $this->assertNotSame('latest', $parts['tag'], "{$context}: tag 'latest' is not an explicit version.");
        $this->assertMatchesRegularExpression(
            '/\d/',
            $parts['tag'],
            "{$context}: tag '{$parts['tag']}' carries no version digits."
        );
    }
}
