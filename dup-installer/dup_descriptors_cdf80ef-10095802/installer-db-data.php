<?php exit; ?>
{
    "CL_-=_-=": "DUPX_DBInstall",
    "post": {
        "view_mode": "basic",
        "dbname": "local",
        "dbuser": "root",
        "dbpass": "root",
        "dbport": null,
        "dbmysqlmode": "DEFAULT",
        "dbmysqlmode_opts": "",
        "cpnl-host": "https:\/\/krone-local.local:2083",
        "cpnl-user": "",
        "cpnl-pass": "",
        "cpnl-dbuser-chk": false,
        "pos": 79778183,
        "pass": 1,
        "first_chunk": false,
        "dbchunk_retry": 0,
        "continue_chunking": false,
        "progress": 100,
        "delimiter": ";",
        "is_error": 0,
        "error_msg": ""
    },
    "dbaction": "empty",
    "dbcharset": "utf8",
    "dbcollate": "",
    "dbvar_maxtime": "5000",
    "dbvar_maxpacks": "268435456",
    "dbvar_sqlmode": "STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION",
    "dbDumpIterator": {
        "CL_-=_-=": "Duplicator\\Installer\\Core\\Deploy\\Database\\DbDumpIterator",
        "pos": 1,
        "sqlDumpFiles": [
            [
                "D:\/dev\/kronelocal\/app\/public\/dup-installer\/dup_descriptors_cdf80ef-10095802\/db_dumps\/20261210095802-dump.sql",
                79778183
            ]
        ],
        "totalSize": 79778183
    },
    "table_count": 0,
    "table_rows": 0,
    "query_errs": 0,
    "drop_tbl_log": 191,
    "rename_tbl_log": 0,
    "dbquery_errs": 0,
    "dbquery_rows": 2722,
    "dbtable_count": 179,
    "dbtable_rows": 193892,
    "profile_start": 1796899290.596786,
    "start_microtime": 1796899290.5967851,
    "thread_start_time": 1796899300.651849,
    "dbsplit_creates": true,
    "setQueries": [
        "\/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE *\/;",
        "\/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 *\/;",
        "\/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 *\/;",
        "\/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' *\/;",
        "\/*!40101 SET @saved_cs_client     = @@character_set_client *\/;",
        "SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;"
    ],
    "dbUserMode": {
        "CL_-=_-=": "Duplicator\\Installer\\Core\\Deploy\\Database\\DbUserMode",
        "targetUsersById": [],
        "usersAutoIncrement": -1,
        "usersMetaAutoIncrement": -1,
        "addedUsers": [],
        "mappingIds": [],
        "existingsMetaIsd": [],
        "userTableNumCols": 0,
        "userMode": "overwrite",
        "prefixMetaRegexCheck": "\/^ntwc_(?:(\\d+)_)?(.*)$\/",
        "prefixMetaMapping": [
            "ntwc_"
        ]
    },
    "queryFixes": {
        "CL_-=_-=": "Duplicator\\Installer\\Core\\Deploy\\Database\\QueryFixes",
        "globalRules": {
            "search": [
                "\/^(\\s*(?:\\\/\\*!\\d+\\s)?\\s*(?:CREATE.+)?DEFINER\\s*=)([^\\*\\s]+)(.*)$\/m",
                "\/^(\\s*CREATE.+(?:PROCEDURE|FUNCTION)[\\s\\S]*)(BEGIN)([\\s\\S]*)$\/",
                "\/(^.*(?:CHARSET|CHARACTER SET)\\s*[\\s=]\\s*[`'\"]?)([^`'\"\\s;,\\\\]+)([`'\"]?\\s.*COLLATE\\s*[\\s=]\\s*[`'\"]?)((?:utf8mb3_uca1400_ai_ci))([`'\"]?[\\s;,].*$)\/m",
                "\/(^.*COLLATE\\s*[\\s=]\\s*[`'\"]?)((?:utf8mb3_uca1400_ai_ci))([`'\"]?\\s.*(?:CHARSET|CHARACTER SET)\\s*[\\s=]\\s*[`'\"]?)([^`'\"\\s;,\\\\]+)([`'\"]?.*$)\/m",
                "\/(^.*COLLATE\\s*[\\s=]\\s*[`'\"]?)((?:utf8mb3_uca1400_ai_ci))([`'\"]?[\\s;,].*$)\/m"
            ],
            "replace": [
                "$1`root`@`localhost`$3",
                "$1SQL SECURITY INVOKER\n$2$3",
                "$1utf8$3utf8_general_ci$5",
                "$1utf8_general_ci$3utf8$5",
                "$1utf8_general_ci$3"
            ]
        },
        "tablesPrefixRules": []
    }
}