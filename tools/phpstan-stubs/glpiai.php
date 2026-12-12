<?php

/**
 * -------------------------------------------------------------------------
 * metademands plugin for GLPI
 * Copyright (C) 2018-2026 by the metademands Development Team.
 *
 * https://github.com/InfotelGLPI/metademands
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of metademands.
 *
 * metademands is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * metademands is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with metademands. If not, see <http://www.gnu.org/licenses/>.
 * --------------------------------------------------------------------------
 */

/**
 * PHPStan-only stub for the optional `glpiai` plugin dependency.
 *
 * The text assistant (TextAssistant) asks the AI provider of the glpiai plugin to turn a
 * description into blocks and fields, when that plugin is active. This stub declares the part
 * of its API that the assistant calls, so that static analysis does not depend on the glpiai
 * plugin being present on disk. It is never loaded at runtime and is stripped from the release
 * archive (tools/).
 */

namespace GlpiPlugin\Glpiai\Enum {
    enum ProviderEnum: string
    {
        case OPENAI = 'openai';
    }

    enum PermissionEnum: string
    {
        case FEATURE_ACCESS = 'feature::access';
    }
}

namespace GlpiPlugin\Glpiai {
    use GlpiPlugin\Glpiai\Enum\PermissionEnum;

    class Profile extends \Profile
    {
        public static function currentProfileHasUse(PermissionEnum $permission): bool
        {
            return false;
        }
    }
}

namespace GlpiPlugin\Glpiai\Model\TokenUsage {
    final readonly class TokenUsageContext
    {
        public function __construct(
            private string $feature_key = 'unknown',
            private string $itemtype = '',
            private int $items_id = 0,
        ) {}
    }
}

namespace GlpiPlugin\Glpiai\Model {
    final readonly class ProviderCallResult
    {
        public function getContent(): string
        {
            return '';
        }

        /** @return array<mixed>|null */
        public function getStructuredOutput(): ?array
        {
            return null;
        }
    }
}

namespace GlpiPlugin\Glpiai\Service {
    use GlpiPlugin\Glpiai\Enum\ProviderEnum;
    use GlpiPlugin\Glpiai\Model\ProviderCallResult;
    use GlpiPlugin\Glpiai\Model\TokenUsage\TokenUsageContext;

    final class ProviderService
    {
        public static function getInstance(): static
        {
            return new static();
        }

        public function getDefaultProvider(): ?ProviderEnum
        {
            return null;
        }

        public function isConfigured(ProviderEnum $provider): bool
        {
            return false;
        }

        /** @return array<string, mixed> */
        public function getProviderConfig(ProviderEnum $provider): array
        {
            return [];
        }
    }

    final class ProviderCallService
    {
        public static function getInstance(): static
        {
            return new static();
        }

        /** @param array<string, mixed> $options */
        public function call(
            ProviderEnum $provider,
            string $prompt,
            ?string $user_prompt = null,
            ?string $model = null,
            array $options = [],
            bool $use_mcp_tools = false,
            ?TokenUsageContext $usage_context = null,
            bool $release_session_lock = true,
            ?float $max_duration = null,
        ): ?ProviderCallResult {
            return null;
        }
    }
}
