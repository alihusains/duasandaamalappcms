<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\CmsHistoryTool;
use App\Mcp\Tools\DashboardSummaryTool;
use App\Mcp\Tools\ManageCategoriesTool;
use App\Mcp\Tools\ManageEventsTool;
use App\Mcp\Tools\ManageItemsTool;
use App\Mcp\Tools\ManageLanguagesTool;
use App\Mcp\Tools\ManageMajmuoTool;
use App\Mcp\Tools\ManageNotificationsTool;
use App\Mcp\Tools\ManageQuranTool;
use App\Mcp\Tools\ManageSettingsTool;
use App\Mcp\Tools\ManageUsersTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;

#[Name('Duas and Aamal App Admin')]
#[Version('1.0.0')]
#[Instructions('Admin and CMS tools for Duas and Aamal App. You can manage users, notifications, app settings, categories, items (duas), events, languages, Quran translations, Majmuo sync/mapping/pending review and view history. Check the exact record or category before you change or delete data. Delete actions and rejecting pending changes cannot be undone. Majmuo sync never overwrites approved local content; review pending changes before applying.')]
class AdminServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        DashboardSummaryTool::class,
        ManageUsersTool::class,
        ManageNotificationsTool::class,
        ManageSettingsTool::class,
        ManageCategoriesTool::class,
        ManageItemsTool::class,
        ManageEventsTool::class,
        ManageLanguagesTool::class,
        ManageQuranTool::class,
        ManageMajmuoTool::class,
        CmsHistoryTool::class,
    ];
}
