<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\UsageLogs;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'AIUsageLogs')]
class DBAIUsageLogModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'AIUsageLog';

	public const string TABLE_NAME = 'AIUsageLogs';

	public const string ENTITY_CLASS = 'DDD\Domain\AI\Entities\UsageLogs\AIUsageLog';

	#[ORM\Column(type: 'integer')]
	public ?int $accountId;

	#[ORM\Column(type: 'string')]
	public string $feature;

	#[ORM\Column(type: 'string')]
	public ?string $usageScope;

	#[ORM\Column(type: 'string')]
	public ?string $envelopeScope;

	#[ORM\Column(type: 'string')]
	public ?string $sourceName;

	#[ORM\Column(type: 'string')]
	public ?string $aiModelName;

	#[ORM\Column(type: 'string')]
	public ?string $aiPromptName;

	#[ORM\Column(type: 'integer')]
	public ?int $inputTokens;

	#[ORM\Column(type: 'integer')]
	public ?int $outputTokens;

	#[ORM\Column(type: 'integer')]
	public ?int $cachedInputTokens;

	#[ORM\Column(type: 'integer')]
	public ?int $cacheWriteTokens;

	#[ORM\Column(type: 'integer')]
	public ?int $reasoningOutputTokens;

	#[ORM\Column(type: 'integer')]
	public ?int $webSearchCount;

	#[ORM\Column(type: 'float')]
	public ?float $sessionSeconds;

	#[ORM\Column(type: 'float')]
	public float $costInUSD;

	#[ORM\Column(type: 'string')]
	public ?string $initiatedBy;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

	#[ORM\ManyToOne(targetEntity: DBAccountModel::class)]
	#[ORM\JoinColumn(name: 'accountId', referencedColumnName: 'id')]
	public ?DBAccountModel $account;

}