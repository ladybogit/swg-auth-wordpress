<?php
// Shared allowlist for WordPress and the game host. No unlisted fields leave the server.
if ( !defined('ABSPATH') && PHP_SAPI !== 'cli' ) exit;
function swg_cfg_map() {
    static $map = array(
        'BestineEvents.MuseumEventDuration' => array('swg-auth-MuseumEventDuration', 'number'),
        'BestineEvents.PoliticianEventDuration' => array('swg-auth-PoliticianEventDuration', 'number'),
        'CentralServer.startPlanet=corellia' => array('swg-auth-enable-corellia', 'planet'),
        'CentralServer.startPlanet=dantooine' => array('swg-auth-enable-dantooine', 'planet'),
        'CentralServer.startPlanet=dathomir' => array('swg-auth-enable-dathomir', 'planet'),
        'CentralServer.startPlanet=endor' => array('swg-auth-enable-endor', 'planet'),
        'CentralServer.startPlanet=lok' => array('swg-auth-enable-lok', 'planet'),
        'CentralServer.startPlanet=kashyyyk_dead_forest' => array('swg-auth-enable-kashyyyk-dead-forest', 'planet'),
        'CentralServer.startPlanet=kashyyyk_hunting' => array('swg-auth-enable-kashyyyk-hunting', 'planet'),
        'CentralServer.startPlanet=kashyyyk_main' => array('swg-auth-enable-kashyyyk-main', 'planet'),
        'CentralServer.startPlanet=kashyyyk_north_dungeons' => array('swg-auth-enable-kashyyyk-north-dungeons', 'planet'),
        'CentralServer.startPlanet=kashyyyk_pob_dungeons' => array('swg-auth-enable-kashyyyk-pob-dungeons', 'planet'),
        'CentralServer.startPlanet=kashyyyk_rryatt_trail' => array('swg-auth-enable-kashyyyk-rryatt-trail', 'planet'),
        'CentralServer.startPlanet=kashyyyk_south_dungeons' => array('swg-auth-enable-kashyyyk-south-dungeons', 'planet'),
        'CentralServer.startPlanet=mustafar' => array('swg-auth-enable-mustafar', 'planet'),
        'CentralServer.startPlanet=naboo' => array('swg-auth-enable-naboo', 'planet'),
        'CentralServer.startPlanet=rori' => array('swg-auth-enable-rori', 'planet'),
        'CentralServer.startPlanet=talus' => array('swg-auth-enable-talus', 'planet'),
        'CentralServer.startPlanet=tatooine' => array('swg-auth-enable-tatooine', 'planet'),
        'CentralServer.startPlanet=yavin4' => array('swg-auth-enable-yavin4', 'planet'),
        'CentralServer.startPlanet=space_corellia' => array('swg-auth-enable-space-corellia', 'planet'),
        'CentralServer.startPlanet=space_dantooine' => array('swg-auth-enable-space-dantooine', 'planet'),
        'CentralServer.startPlanet=space_dathomir' => array('swg-auth-enable-space-dathomir', 'planet'),
        'CentralServer.startPlanet=space_endor' => array('swg-auth-enable-space-endor', 'planet'),
        'CentralServer.startPlanet=space_lok' => array('swg-auth-enable-space-lok', 'planet'),
        'CentralServer.startPlanet=space_kashyyyk' => array('swg-auth-enable-space-kashyyyk', 'planet'),
        'CentralServer.startPlanet=space_naboo' => array('swg-auth-enable-space-naboo', 'planet'),
        'CentralServer.startPlanet=space_nova_orion' => array('swg-auth-enable-space-nova-orion', 'planet'),
        'CentralServer.startPlanet=space_tatooine' => array('swg-auth-enable-space-tatooine', 'planet'),
        'CentralServer.startPlanet=space_yavin4' => array('swg-auth-enable-space-yavin4', 'planet'),
        'CentralServer.startPlanet=space_heavy1' => array('swg-auth-enable-space-heavy1', 'planet'),
        'CentralServer.startPlanet=space_light1' => array('swg-auth-enable-space-light1', 'planet'),
        'CentralServer.startPlanet=tutorial' => array('swg-auth-enable-tutorial', 'planet'),
        'CentralServer.startPlanet=dungeon1' => array('swg-auth-enable-dungeon1', 'planet'),
        'CentralServer.startPlanet=adventure1' => array('swg-auth-enable-adventure1', 'planet'),
        'CentralServer.startPlanet=adventure2' => array('swg-auth-enable-adventure2', 'planet'),
        'CentralServer.startPlanet=space_npe_falcon' => array('swg-auth-enable-space-npe-falcon', 'planet'),
        'CentralServer.startPlanet=space_npe_falcon_2' => array('swg-auth-enable-space-npe-falcon-2', 'planet'),
        'CentralServer.startPlanet=space_npe_falcon_3' => array('swg-auth-enable-space-npe-falcon-3', 'planet'),
        'CentralServer.startPlanet=space_ord_mantell' => array('swg-auth-enable-space-ord-mantell', 'planet'),
        'CentralServer.chatServiceBindInterface' => array('swg-auth-chatServiceBindInterface', 'host'),
        'CentralServer.clusterName' => array('swg-auth-cluster-name', 'name'),
        'CentralServer.customerServiceBindInterface' => array('swg-auth-customerServiceBindInterface', 'host'),
        'CentralServer.developmentMode' => array('swg-auth-developmentMode', 'bool'),
        'CentralServer.newbieTutorialEnabled' => array('swg-auth-newbieTutorialEnabled', 'bool'),
        'CentralServer.webUpdateIntervalSeconds' => array('swg-auth-webUpdateIntervalSeconds', 'number'),
        'CharacterBuilder.itvMinUsageLevel' => array('swg-auth-itvMinUsageLevel', 'number'),
        'CharacterBuilder.armorEnabled' => array('swg-auth-armorEnabled', 'bool'),
        'CharacterBuilder.BestResourcesEnabled' => array('swg-auth-BestResourcesEnabled', 'bool'),
        'CharacterBuilder.buffsEnabled' => array('swg-auth-buffsEnabled', 'bool'),
        'CharacterBuilder.builderEnabled' => array('swg-auth-builderEnabled', 'bool'),
        'CharacterBuilder.commandsEnabled' => array('swg-auth-commandsEnabled', 'bool'),
        'CharacterBuilder.craftingEnabled' => array('swg-auth-craftingEnabled', 'bool'),
        'CharacterBuilder.creditsEnabled' => array('swg-auth-creditsEnabled', 'bool'),
        'CharacterBuilder.deedsEnabled' => array('swg-auth-deedsEnabled', 'bool'),
        'CharacterBuilder.devEnabled' => array('swg-auth-devEnabled', 'bool'),
        'CharacterBuilder.DraftSchematicsEnabled' => array('swg-auth-DraftSchematicsEnabled', 'bool'),
        'CharacterBuilder.factionEnabled' => array('swg-auth-factionEnabled', 'bool'),
        'CharacterBuilder.HeroicFlagEnabled' => array('swg-auth-HeroicFlagEnabled', 'bool'),
        'CharacterBuilder.jediEnabled' => array('swg-auth-jediEnabled', 'bool'),
        'CharacterBuilder.miscitemEnabled' => array('swg-auth-miscitemEnabled', 'bool'),
        'CharacterBuilder.pahallEnabled' => array('swg-auth-pahallEnabled', 'bool'),
        'CharacterBuilder.petsEnabled' => array('swg-auth-petsEnabled', 'bool'),
        'CharacterBuilder.questEnabled' => array('swg-auth-questEnabled', 'bool'),
        'CharacterBuilder.resourcesEnabled' => array('swg-auth-resourcesEnabled', 'bool'),
        'CharacterBuilder.shipsEnabled' => array('swg-auth-shipsEnabled', 'bool'),
        'CharacterBuilder.skillsEnabled' => array('swg-auth-skillsEnabled', 'bool'),
        'CharacterBuilder.vehiclesEnabled' => array('swg-auth-vehiclesEnabled', 'bool'),
        'CharacterBuilder.warpsEnabled' => array('swg-auth-warpsEnabled', 'bool'),
        'CharacterBuilder.weaponsEnabled' => array('swg-auth-weaponsEnabled', 'bool'),
        'ChatServer.centralServerAddress' => array('swg-auth-server-ip', 'host'),
        'ChatServer.clusterName' => array('swg-auth-cluster-name', 'name'),
        'ChatServer.gatewayServerIP' => array('swg-auth-gatewayServerIP', 'host'),
        'ChatServer.gatewayServerPort' => array('swg-auth-gatewayServerPort', 'number'),
        'ChatServer.registrarHost' => array('swg-auth-registrarHost', 'host'),
        'ChatServer.registrarPort' => array('swg-auth-registrarPort', 'number'),
        'CommodityServer.minutesActiveToUnaccessed' => array('swg-auth-minutesActiveToUnaccessed', 'number'),
        'CommodityServer.minutesUnaccessedToEndangered' => array('swg-auth-minutesUnaccessedToEndangered', 'number'),
        'CommodityServer.minutesEmptyToEndangered' => array('swg-auth-minutesEmptyToEndangered', 'number'),
        'CommodityServer.minutesEndangeredToRemoved' => array('swg-auth-minutesEndangeredToRemoved', 'number'),
        'CommodityServer.minutesVendorAuctionTimer' => array('swg-auth-minutesVendorAuctionTimer', 'number'),
        'CommodityServer.minutesVendorItemTimer' => array('swg-auth-minutesVendorItemTimer', 'number'),
        'ConnectionServer.chatServiceBindInterface' => array('swg-auth-chatServiceBindInterface', 'host'),
        'ConnectionServer.clientOverflowLimit' => array('swg-auth-clientOverflowLimit', 'number'),
        'ConnectionServer.customerServiceBindInterface' => array('swg-auth-customerServiceBindInterface', 'host'),
        'ConnectionServer.disableWorldSnapshot' => array('swg-auth-disableWorldSnapshot', 'bool'),
        'ConnectionServer.pingPort' => array('swg-auth-pingPort', 'number'),
        'ConnectionServer.sessionType' => array('swg-auth-sessionType', 'number'),
        'ConnectionServer.disableSessionLogout' => array('swg-auth-disableSessionLogout', 'bool'),
        'ConnectionServer.sessionRecordPlayTime' => array('swg-auth-sessionRecordPlayTime', 'bool'),
        'ConnectionServer.timeBetweenSessionUpdates' => array('swg-auth-timeBetweenSessionUpdates', 'number'),
        'ConnectionServer.validateClientVersion' => array('swg-auth-validateClientVersion', 'bool'),
        'ConnectionServer.validateStationKey' => array('swg-auth-validateStationKey', 'bool'),
        'Custom.dailyMissionXpLimit' => array('swg-auth-dailyMissionXpLimit', 'number'),
        'Custom.grantElderBuff' => array('swg-auth-grantElderBuff', 'bool'),
        'Custom.grantEsbAnniversaryRewards' => array('swg-auth-grantEsbAnniversaryRewards', 'bool'),
        'Custom.grantEsbAnniversaryRewardsWeek1' => array('swg-auth-grantEsbAnniversaryRewardsWeek1', 'bool'),
        'Custom.grantEsbAnniversaryRewardsWeek2' => array('swg-auth-grantEsbAnniversaryRewardsWeek2', 'bool'),
        'Custom.grantEsbAnniversaryRewardsWeek3' => array('swg-auth-grantEsbAnniversaryRewardsWeek3', 'bool'),
        'Custom.grantEsbAnniversaryRewardsWeek4' => array('swg-auth-grantEsbAnniversaryRewardsWeek4', 'bool'),
        'Custom.reverseEngineeringBonusMultiplier' => array('swg-auth-reverseEngineeringBonusMultiplier', 'number'),
        'dbProcess.centralServerAddress' => array('swg-auth-server-ip', 'host'),
        'dbProcess.loaderThreads' => array('swg-auth-loaderThreads', 'number'),
        'dbProcess.persisterThreads' => array('swg-auth-persisterThreads', 'number'),
        'dbProcess.sharedLoginMode' => array('swg-auth-sharedLoginMode', 'bool'),
        'dbProcess.useTemplates' => array('swg-auth-useTemplates', 'bool'),
        'Dungeon.Corellian_Corvette_Imperial' => array('swg-auth-Corellian_Corvette_Imperial', 'bool'),
        'Dungeon.Corellian_Corvette_Neutral' => array('swg-auth-Corellian_Corvette_Neutral', 'bool'),
        'Dungeon.Corellian_Corvette_Rebel' => array('swg-auth-Corellian_Corvette_Rebel', 'bool'),
        'Dungeon.Death_Watch' => array('swg-auth-Death_Watch', 'bool'),
        'Dungeon.Geonosian' => array('swg-auth-Geonosian', 'bool'),
        'Dungeon.serverSwitch' => array('swg-auth-serverSwitch', 'bool'),
        'EventTeam.anniversary' => array('swg-auth-anniversary', 'bool'),
        'EventTeam.forceFoolsDay' => array('swg-auth-forceFoolsDay', 'bool'),
        'EventTeam.gcwraid' => array('swg-auth-gcwraid', 'bool'),
        'EventTeam.goldenTicket' => array('swg-auth-goldenTicket', 'bool'),
        'EventTeam.goldenTicketDropChance' => array('swg-auth-goldenTicketDropChance', 'number'),
        'EventTeam.goldenTicketsAvailable' => array('swg-auth-goldenTicketsAvailable', 'number'),
        'EventTeam.restussEvent' => array('swg-auth-restussEvent', 'bool'),
        'EventTeam.restussPhase' => array('swg-auth-restussPhase', 'phase'),
        'EventTeam.restussProgressionOn' => array('swg-auth-restussProgressionOn', 'bool'),
        'GameServer.chroniclesXpModifier' => array('swg-auth-chroniclesXpModifier', 'number'),
        'GameServer.gcwPointBonus' => array('swg-auth-gcwPointBonus', 'number'),
        'GameServer.gcwTokenBonus' => array('swg-auth-gcwTokenBonus', 'number'),
        'GameServer.harvesterExtractionRateMultiplier' => array('swg-auth-harvesterExtractionRateMultiplier', 'number'),
        'GameServer.xpMultiplier' => array('swg-auth-xpMultiplier', 'number'),
        'GameServer.empireday_ceremony' => array('swg-auth-empireday_ceremony', 'bool'),
        'GameServer.foolsDay' => array('swg-auth-foolsDay', 'bool'),
        'GameServer.halloween' => array('swg-auth-halloween', 'bool'),
        'GameServer.lifeday' => array('swg-auth-lifeday', 'bool'),
        'GameServer.loveday' => array('swg-auth-loveday', 'bool'),
        'GameServer.adminGodToAll' => array('swg-auth-adminGodToAll', 'bool'),
        'GameServer.adminGodToAllGodLevel' => array('swg-auth-adminGodToAllGodLevel', 'number'),
        'GameServer.aiLoggingEnabled' => array('swg-auth-aiLoggingEnabled', 'bool'),
        'GameServer.allowMasterObjectCreation' => array('swg-auth-allowMasterObjectCreation', 'bool'),
        'GameServer.enableAbandonedHousePackup' => array('swg-auth-enableAbandonedHousePackup', 'bool'),
        'GameServer.allowPlayersToPackAbandonedStructures' => array('swg-auth-allowPlayersToPackAbandonedStructures', 'bool'),
        'GameServer.allowPlayersToPackVendors' => array('swg-auth-allowPlayersToPackVendors', 'bool'),
        'GameServer.centralServerAddress' => array('swg-auth-server-ip', 'host'),
        'GameServer.chroniclesChroniclerGoldTokenChanceOverride' => array('swg-auth-chroniclesChroniclerGoldTokenChanceOverride', 'number'),
        'GameServer.chroniclesChroniclerSilverTokenNumModifier' => array('swg-auth-chroniclesChroniclerSilverTokenNumModifier', 'number'),
        'GameServer.chroniclesQuestorGoldTokenChanceOverride' => array('swg-auth-chroniclesQuestorGoldTokenChanceOverride', 'number'),
        'GameServer.chroniclesQuestorSilverTokenNumModifier' => array('swg-auth-chroniclesQuestorSilverTokenNumModifier', 'number'),
        'GameServer.combatUpgradeReward' => array('swg-auth-combatUpgradeReward', 'bool'),
        'GameServer.commoditiesMarketEnabled' => array('swg-auth-commoditiesMarketEnabled', 'bool'),
        'GameServer.createAppearances' => array('swg-auth-createAppearances', 'bool'),
        'GameServer.createZoneObjects' => array('swg-auth-createZoneObjects', 'bool'),
        'GameServer.debugMode' => array('swg-auth-debugMode', 'bool'),
        'GameServer.deleteEventProps' => array('swg-auth-deleteEventProps', 'bool'),
        'GameServer.disableResources' => array('swg-auth-disableResources', 'bool'),
        'GameServer.drainRate' => array('swg-auth-drainRate', 'number'),
        'GameServer.enableCovertImperialMercenary' => array('swg-auth-enableCovertImperialMercenary', 'bool'),
        'GameServer.enableCovertRebelMercenary' => array('swg-auth-enableCovertRebelMercenary', 'bool'),
        'GameServer.enableOvertImperialMercenary' => array('swg-auth-enableOvertImperialMercenary', 'bool'),
        'GameServer.enableOvertRebelMercenary' => array('swg-auth-enableOvertRebelMercenary', 'bool'),
        'GameServer.enablePreload' => array('swg-auth-enablePreload', 'bool'),
        'GameServer.fatalOnGoldPobChange' => array('swg-auth-fatalOnGoldPobChange', 'bool'),
        'GameServer.flashSpeederReward' => array('swg-auth-flashSpeederReward', 'bool'),
        'GameServer.gcwcitybestine' => array('swg-auth-gcwcitybestine', 'bool'),
        'GameServer.gcwcitydearic' => array('swg-auth-gcwcitydearic', 'bool'),
        'GameServer.gcwcitykeren' => array('swg-auth-gcwcitykeren', 'bool'),
        'GameServer.gcwInvasionCityMaximumRunning' => array('swg-auth-gcwInvasionCityMaximumRunning', 'number'),
        'GameServer.gcwInvasionCycleTime' => array('swg-auth-gcwInvasionCycleTime', 'number'),
        'GameServer.grantGift' => array('swg-auth-grantGift', 'bool'),
        'GameServer.hibernateDistance' => array('swg-auth-hibernateDistance', 'number'),
        'GameServer.hibernateEnabled' => array('swg-auth-hibernateEnabled', 'bool'),
        'GameServer.hibernateProxies' => array('swg-auth-hibernateProxies', 'bool'),
        'GameServer.idleLogoutTimeSec' => array('swg-auth-idleLogoutTimeSec', 'number'),
        'GameServer.javaConsoleDebugMessages' => array('swg-auth-javaConsoleDebugMessages', 'bool'),
        'GameServer.javaEngineProfiling' => array('swg-auth-javaEngineProfiling', 'bool'),
        'GameServer.javaLocalRefLimit' => array('swg-auth-javaLocalRefLimit', 'number'),
        'GameServer.maxGoldNetworkId' => array('swg-auth-maxGoldNetworkId', 'number'),
        'GameServer.maxItemAttribBonus' => array('swg-auth-maxItemAttribBonus', 'number'),
        'GameServer.maxObjectSkillModBonus' => array('swg-auth-maxObjectSkillModBonus', 'number'),
        'GameServer.maxRespecCount' => array('swg-auth-maxRespecCount', 'number'),
        'GameServer.maxSocketSkillModBonus' => array('swg-auth-maxSocketSkillModBonus', 'number'),
        'GameServer.minRespecIntervalInSeconds' => array('swg-auth-minRespecIntervalInSeconds', 'number'),
        'GameServer.mountsEnabled' => array('swg-auth-mountsEnabled', 'bool'),
        'GameServer.nameValidationAcceptAll' => array('swg-auth-nameValidationAcceptAll', 'bool'),
        'GameServer.regenActionScale' => array('swg-auth-regenActionScale', 'number'),
        'GameServer.regenBase' => array('swg-auth-regenBase', 'number'),
        'GameServer.regenConstant' => array('swg-auth-regenConstant', 'number'),
        'GameServer.regenerationRate' => array('swg-auth-regenerationRate', 'number'),
        'GameServer.regenHealthScale' => array('swg-auth-regenHealthScale', 'number'),
        'GameServer.regenMindScale' => array('swg-auth-regenMindScale', 'number'),
        'GameServer.regenScale' => array('swg-auth-regenScale', 'number'),
        'GameServer.reservedObjectIds' => array('swg-auth-reservedObjectIds', 'number'),
        'GameServer.respecDurationAllowedInSeconds' => array('swg-auth-respecDurationAllowedInSeconds', 'number'),
        'GameServer.rlsDropChance' => array('swg-auth-rlsDropChance', 'number'),
        'GameServer.rlsEnabled' => array('swg-auth-rlsEnabled', 'bool'),
        'GameServer.rlsExceptionalDropChance' => array('swg-auth-rlsExceptionalDropChance', 'number'),
        'GameServer.rlsLegendaryDropChance' => array('swg-auth-rlsLegendaryDropChance', 'number'),
        'GameServer.rlsMaxLevelsAbovePlayerLevel' => array('swg-auth-rlsMaxLevelsAbovePlayerLevel', 'number'),
        'GameServer.rlsMaxLevelsBelowPlayerLevel' => array('swg-auth-rlsMaxLevelsBelowPlayerLevel', 'number'),
        'GameServer.rlsMinDistanceFromLastLoot' => array('swg-auth-rlsMinDistanceFromLastLoot', 'number'),
        'GameServer.rlsMinTimeBetweenAwards' => array('swg-auth-rlsMinTimeBetweenAwards', 'number'),
        'GameServer.rlsRareDropChance' => array('swg-auth-rlsRareDropChance', 'number'),
        'GameServer.scriptWatcherInterruptTime' => array('swg-auth-scriptWatcherInterruptTime', 'number'),
        'GameServer.scriptWatcherWarnTime' => array('swg-auth-scriptWatcherWarnTime', 'number'),
        'GameServer.sendBreadcrumbs' => array('swg-auth-sendBreadcrumbs', 'bool'),
        'GameServer.sendPlayerTransform' => array('swg-auth-sendPlayerTransform', 'bool'),
        'GameServer.serverLoadLevel' => array('swg-auth-serverLoadLevel', 'level'),
        'GameServer.serverSpawnLimit' => array('swg-auth-serverSpawnLimit', 'number'),
        'GameServer.spaceGcwCorelliaActive' => array('swg-auth-spaceGcwCorelliaActive', 'bool'),
        'GameServer.spaceGcwCorelliaDelay' => array('swg-auth-spaceGcwCorelliaDelay', 'number'),
        'GameServer.spaceGcwCorelliaStagger' => array('swg-auth-spaceGcwCorelliaStagger', 'number'),
        'GameServer.spaceGcwDantooineActive' => array('swg-auth-spaceGcwDantooineActive', 'bool'),
        'GameServer.spaceGcwDantooineDelay' => array('swg-auth-spaceGcwDantooineDelay', 'number'),
        'GameServer.spaceGcwDantooineStagger' => array('swg-auth-spaceGcwDantooineStagger', 'number'),
        'GameServer.spaceGcwGunshipPlayerCeiling' => array('swg-auth-spaceGcwGunshipPlayerCeiling', 'number'),
        'GameServer.spaceGcwLengthOfBattle' => array('swg-auth-spaceGcwLengthOfBattle', 'number'),
        'GameServer.spaceGcwLokActive' => array('swg-auth-spaceGcwLokActive', 'bool'),
        'GameServer.spaceGcwLokDelay' => array('swg-auth-spaceGcwLokDelay', 'number'),
        'GameServer.spaceGcwLokStagger' => array('swg-auth-spaceGcwLokStagger', 'number'),
        'GameServer.spaceGcwLossPointModifier' => array('swg-auth-spaceGcwLossPointModifier', 'number'),
        'GameServer.spaceGcwLossTokenModifier' => array('swg-auth-spaceGcwLossTokenModifier', 'number'),
        'GameServer.spaceGcwMaxSupportShips' => array('swg-auth-spaceGcwMaxSupportShips', 'number'),
        'GameServer.spaceGcwNabooActive' => array('swg-auth-spaceGcwNabooActive', 'bool'),
        'GameServer.spaceGcwNabooDelay' => array('swg-auth-spaceGcwNabooDelay', 'number'),
        'GameServer.spaceGcwNabooStagger' => array('swg-auth-spaceGcwNabooStagger', 'number'),
        'GameServer.spaceGcwPobPlayerCeiling' => array('swg-auth-spaceGcwPobPlayerCeiling', 'number'),
        'GameServer.spaceGcwPointAward' => array('swg-auth-spaceGcwPointAward', 'number'),
        'GameServer.spaceGcwPrepatoryTime' => array('swg-auth-spaceGcwPrepatoryTime', 'number'),
        'GameServer.spaceGcwPvEPointModifier' => array('swg-auth-spaceGcwPvEPointModifier', 'number'),
        'GameServer.spaceGcwPvETokenModifier' => array('swg-auth-spaceGcwPvETokenModifier', 'number'),
        'GameServer.spaceGcwPvPPointModifier' => array('swg-auth-spaceGcwPvPPointModifier', 'number'),
        'GameServer.spaceGcwPvPTokenModifier' => array('swg-auth-spaceGcwPvPTokenModifier', 'number'),
        'GameServer.spaceGcwTatooineActive' => array('swg-auth-spaceGcwTatooineActive', 'bool'),
        'GameServer.spaceGcwTatooineDelay' => array('swg-auth-spaceGcwTatooineDelay', 'number'),
        'GameServer.spaceGcwTatooineStagger' => array('swg-auth-spaceGcwTatooineStagger', 'number'),
        'GameServer.spaceGcwTokenAward' => array('swg-auth-spaceGcwTokenAward', 'number'),
        'GameServer.spaceGcwTotalSupportSpawn' => array('swg-auth-spaceGcwTotalSupportSpawn', 'number'),
        'GameServer.spaceGcwWinPointModifier' => array('swg-auth-spaceGcwWinPointModifier', 'number'),
        'GameServer.spaceGcwWinTokenModifier' => array('swg-auth-spaceGcwWinTokenModifier', 'number'),
        'GameServer.spawnAllResources' => array('swg-auth-spawnAllResources', 'bool'),
        'GameServer.startX' => array('swg-auth-startX', 'number'),
        'GameServer.startY' => array('swg-auth-startY', 'number'),
        'GameServer.startZ' => array('swg-auth-startZ', 'number'),
        'GameServer.suiListLimit' => array('swg-auth-suiListLimit', 'number'),
        'GameServer.useTemplates' => array('swg-auth-useTemplates', 'bool'),
        'GameServer.veteranDebugEnableOverrideAccountAge' => array('swg-auth-veteranDebugEnableOverrideAccountAge', 'number'),
        'GameServer.veteranDebugTriggerAll' => array('swg-auth-veteranDebugTriggerAll', 'bool'),
        'LoginPing.passthroughMode' => array('swg-auth-passthroughMode', 'bool'),
        'LoginServer.developmentMode' => array('swg-auth-developmentMode', 'bool'),
        'LoginServer.easyExternalAccess' => array('swg-auth-easyExternalAccess', 'bool'),
        'LoginServer.sessionType' => array('swg-auth-sessionType', 'number'),
        'LoginServer.doSessionLogin' => array('swg-auth-doSessionLogin', 'bool'),
        'LoginServer.doConsumption' => array('swg-auth-doConsumption', 'bool'),
        'LoginServer.validateClientVersion' => array('swg-auth-validateClientVersion', 'bool'),
        'LoginServer.validateStationKey' => array('swg-auth-validateStationKey', 'bool'),
        'PlanetServer.loadWholePlanet' => array('swg-auth-loadWholePlanet', 'bool'),
        'PlanetServer.numTutorialServers' => array('swg-auth-numTutorialServers', 'number'),
        'Quest.CommunityCraftingLimit' => array('swg-auth-CommunityCraftingLimit', 'number'),
        'Quest.CraftingContract' => array('swg-auth-CraftingContract', 'bool'),
        'Quest.CrowdPleaser' => array('swg-auth-CrowdPleaser', 'bool'),
        'ScriptFlags.liveSpaceServer' => array('swg-auth-liveSpaceServer', 'bool'),
        'ScriptFlags.npeSequencersActive' => array('swg-auth-npeSequencersActive', 'bool'),
        'ScriptFlags.spawnersOn' => array('swg-auth-spawnersOn', 'bool'),
        'ServerMetrics.metricsServerPort' => array('swg-auth-metricsServerPort', 'number'),
        'ServerUtility.externalAdminLevelsEnabled' => array('swg-auth-externalAdminLevelsEnabled', 'bool'),
        'SharedFoundation.debugReportLongFrames' => array('swg-auth-debugReportLongFrames', 'bool'),
        'SharedFoundation.fatalCallStackDepth' => array('swg-auth-fatalCallStackDepth', 'number'),
        'SharedFoundation.frameRateLimit' => array('swg-auth-frameRateLimit', 'number'),
        'SharedFoundation.warningCallStackDepth' => array('swg-auth-warningCallStackDepth', 'number'),
        'SharedNetwork.byteCountWarnThreshold' => array('swg-auth-byteCountWarnThreshold', 'number'),
        'SharedNetwork.congestionWindowMinimum' => array('swg-auth-congestionWindowMinimum', 'number'),
        'SharedNetwork.enableFlushAndConfirmAllData' => array('swg-auth-enableFlushAndConfirmAllData', 'bool'),
        'SharedNetwork.fragmentSize' => array('swg-auth-fragmentSize', 'number'),
        'SharedNetwork.incomingBufferSize' => array('swg-auth-incomingBufferSize', 'number'),
        'SharedNetwork.logBackloggedPacketThreshold' => array('swg-auth-logBackloggedPacketThreshold', 'number'),
        'SharedNetwork.maxOutstandingBytes' => array('swg-auth-maxOutstandingBytes', 'number'),
        'SharedNetwork.maxOutstandingPackets' => array('swg-auth-maxOutstandingPackets', 'number'),
        'SharedNetwork.maxRawPacketSize' => array('swg-auth-maxRawPacketSize', 'number'),
        'SharedNetwork.noDataTimeout' => array('swg-auth-noDataTimeout', 'number'),
        'SharedNetwork.oldestUnacknowledgedTimeout' => array('swg-auth-oldestUnacknowledgedTimeout', 'number'),
        'SharedNetwork.outgoingBufferSize' => array('swg-auth-outgoingBufferSize', 'number'),
        'SharedNetwork.overflowLimit' => array('swg-auth-overflowLimit', 'number'),
        'SharedNetwork.packetHistoryMax' => array('swg-auth-packetHistoryMax', 'number'),
        'SharedNetwork.pooledPacketMax' => array('swg-auth-pooledPacketMax', 'number'),
        'SharedNetwork.pooledPacketSize' => array('swg-auth-pooledPacketSize', 'number'),
        'SharedNetwork.reportMessages' => array('swg-auth-reportMessages', 'bool'),
        'TaskManager.clusterName' => array('swg-auth-cluster-name', 'name'),
        'TaskManager.loginServerAddress' => array('swg-auth-server-ip', 'host'),
        'TaskManager.node0' => array('swg-auth-server-ip', 'host'),
    );
    return $map;
}

function swg_cfg_value( $type, $value ) {
    if ( !is_string($value) || strlen($value) > 100 ) return null;
    if ( $type === 'bool' ) {
        $v = strtolower($value);
        if ( in_array($v, array('true','on','yes','1'), true) ) return 'on';
        if ( in_array($v, array('false','off','no','0'), true) ) return 'off';
        return null;
    }
    $patterns = array(
        'planet'=>'/^on$/D', 'level'=>'/^(light|medium|heavy)$/D', 'phase'=>'/^[012]$/D',
        'number'=>'/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/D',
        'name'=>'/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,63}$/D',
        'host'=>'/^[A-Za-z0-9.:_-]+$/D',
    );
    return isset($patterns[$type]) && preg_match($patterns[$type],$value) ? $value : null;
}

// Validate again on the receiving host. Never accept an option name from the wire.
function swg_cfg_clean( $payload ) {
    if ( !is_array($payload) || !is_array($payload['values'] ?? null) ) return null;
    $clean = array('values'=>array(), 'files'=>array(), 'skipped'=>min(10000,max(0,(int)($payload['skipped'] ?? 0))));
    foreach ( array_slice((array)($payload['files'] ?? array()),0,48) as $file ) {
        if ( is_string($file) && preg_match('~^[A-Za-z0-9_./-]{1,160}\.cfg$~iD',$file) && strpos($file,'..')===false )
            $clean['files'][]=$file;
    }
    foreach ( swg_cfg_map() as $key=>$field ) {
        $row=$payload['values'][$key] ?? null;
        if ( !is_array($row) || !in_array($row[1] ?? null,$clean['files'],true) ) continue;
        $v=swg_cfg_value($field[1],$row[0] ?? null);
        if ( $v!==null ) $clean['values'][$key]=array($v,$row[1]);
    }
    return $clean;
}

function swg_cfg_scan( $root, $observe = null ) {
    $root=realpath($root);
    $data=array('files'=>array(),'values'=>array(),'skipped'=>0);
    if ( !$root ) return $data;
    $dir=$root.'/exe/linux';
    $keys=array_change_key_case(array_combine(array_keys(swg_cfg_map()),array_keys(swg_cfg_map())),CASE_LOWER);
    $stack=array();
    $remaining=4194304;
    $visits=0;
    $read=function($file,$depth) use (&$read,&$data,&$stack,&$remaining,&$visits,$keys,$dir,$root,$observe) {
        $path=realpath($file);
        if ( ++$visits>48 || $depth>10 || !$path || strpos($path,$root.DIRECTORY_SEPARATOR)!==0 ||
            isset($stack[$path]) || !preg_match('/\.cfg$/iD',$path) || !is_file($path) ||
            filesize($path)>$remaining || !($fp=@fopen($path,'rb')) ) {
            if ($observe) $observe(null,null);
            ++$data['skipped'];
            return;
        }
        $remaining-=filesize($path);
        $stack[$path]=true;
        $label=str_replace(DIRECTORY_SEPARATOR,'/',substr($path,strlen($root)+1));
        $data['files'][$label]=$label;
        $section='';
        while ( ($line=fgets($fp))!==false ) {
            $line=trim(preg_replace('/\s*[#;].*$/','',ltrim($line,"\xEF\xBB\xBF")));
            if ( $line==='' || substr($line,0,2)==='//' ) continue;
            if ( preg_match('~^\.include\s+["\x27]?([a-z0-9_./-]+\.cfg)["\x27]?$~iD',$line,$m) ) {
                $next=$dir.'/'.$m[1];
                if ( !is_file($next) ) $next=dirname($path).'/'.$m[1];
                $read($next,$depth+1);
                continue;
            }
            if ( stripos($line,'.include')===0 ) {
                if ($observe) $observe(null,null);
                ++$data['skipped']; continue;
            }
            if ( preg_match('/^\[([\w]+)\]/',$line,$m) ) { $section=$m[1]; continue; }
            if ( !preg_match('/^(\w+)\s*=\s*(.*)$/D',$line,$m) ) continue;
            $value=trim($m[2]," \t\"'");
            $key=strtolower($section.'.'.$m[1]);
            // Local Ops can inspect the effective database settings without exporting them.
            if ($observe) $observe($key,$value);
            if ( $key==='centralserver.startplanet' ) {
                $key.='='.strtolower($value);
                $value='on';
            }
            if ( !isset($keys[$key]) ) continue;
            $id=$keys[$key];
            $v=swg_cfg_value(swg_cfg_map()[$id][1],$value);
            if ( $v===null ) { unset($data['values'][$id]); ++$data['skipped']; continue; }
            $data['values'][$id]=array($v,$label);
        }
        fclose($fp);
        unset($stack[$path]);
    };
    clearstatcache();
    $read($dir.'/servercommon.cfg',0);
    $data['files']=array_values($data['files']);
    return swg_cfg_clean($data);
}
