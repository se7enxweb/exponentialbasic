# Exponential Basic

![20BD8EBA-3B49-4ACB-8252-4165196D87B9_1_102_o](https://github.com/user-attachments/assets/0ff99726-6f4f-41bd-bcd9-105155050888)

Exponential Basic is an open-source project to modernize the classic Exponential 2.x CMS, bringing its functionality up-to-date with PHP 8 standards while retaining its simplicity and community-focused design.

This project is led by [7x](https://se7enx.com) and aims to ensure the long-term viability of Exponential 2.x for community portal solutions and their future portability (export to another cms).

"Please Note: This project is not associated with the original eZ Publish software or its original developer, eZ Systems or Ibexa".

---

 * Current release: Version 2.4.0.11 (Stable) [Release](https://github.com/se7enxweb/exponentialbasic/releases/tag/v2.4.0.11)
 * Download: [zip](https://github.com/se7enxweb/exponentialbasic/archive/refs/tags/v2.4.0.11.zip) or [tar.gz](https://github.com/se7enxweb/exponentialbasic/archive/refs/tags/v2.4.0.11.tar.gz)
 * LICENSE: [GNU GPLv2 (or later)](COPYRIGHT.md)
 * Website:  [https://basic.exponential.earth](https://basic.exponential.earth)
 * Upgrading to 2.4.0.10: [upgrade guide](documentation/upgrade/2.4.0.10-bcrypt-passwords.md) (a database change)
 * Source Code [https://github.com/se7enxweb/exponentialbasic](https://github.com/se7enxweb/exponentialbasic)
 * Maintainer: [7x](https://se7enx.com)
 * Document Last revised: 2026.12.16

---

# About

Read more [about](documentation/ABOUT.md) our project and it's historic value added services it provided early users, developers and businesses in the early 2000s era of web based application development environments and their required systems.

# Installation via Git & GitHub

Follow these steps to set up Exponential Basic via GitHub:

Please note that thr installation of required PHP software packages via [composer](https://getcomposer.org/download/) package manager is required. Download and install composer first before proceeding.

1. Clone the repository:
   ```bash
   git clone https://github.com/se7enxweb/exponentialbasic.git;

2. Navigate to the project directory:
   ```bash 
   cd exponentialbasic;

3. Install dependencies:
   ```bash
    composer install;

## Installation via Composer & Packagist

Follow these steps to set up Exponential Basic via Composer:

Please note that thr installation of required PHP software packages via [composer](https://getcomposer.org/download/) package manager is required. Download and install composer first before proceeding.

1. Clone the latest release:
   ```bash
   composer create-project se7enxweb/exponentialbasic -s dev exponentialbasic;
   cd exponentialbasic

## Configure your installation of the software package

1. Configure your environment:

- Web Server setup a new virtual host for the website(s) that power this software package. There are two by default. User and Admin websites.
  - You will require separate virtual hosts for www and admin domains.

- Database Server
  - You will require a new database and database user and password access configured.

- Filesystem User and Group Permissions

- Generate Exponential Basics Autoloads
  - Use this command: ```cd /path/ro/exponentialbasic;```
```bin/shell/php/ezpgenerateautoloads.php -k;```

- Create the two most used shell script alias commands via Shell script command aliases or by creating symbolic links in Linux / Unix / BSD / GNU.
   - Use this command: ```ln -s ./bin/shell/php/ezpgenerateautoloads.php regenerate-autoloads; ln -s bin/shell/clearcache.sh clear-cache;``` 
   -- Then you can run ```./reginerate-autoloads -k;``` (your shell autocomplete feature will make this easy to type twice. also shell aliases) or run ```./clear;```.

2. Set up your database in your database server.

- You will first need to generate the database SQL file. Run this command: ```cd /path/to/exponentialbasic/; ./bin/shell/db-generate.sh```

- Then load the MySQL Schema SQL file generated from: ```mysql -u user databaseName -p < ./update/generated/publish_mysql.sql;``

- Then load the SQLite Schema SQL file generated from: ```sqlite3 var/site/db/site.db < ./update/generated/publish_sqlite.sql;```

- Or load the PostgreSQL Schema SQL file generated from: ```psql -v ON_ERROR_STOP=1 databaseName -f ./update/generated/publish_postgresql.sql```

2.1 Install Default Content Database Data and Image File Content into a Mysql Database
- Then load the MySQL Default Data SQL file from: ```mysql -u user databaseName -p < ./update/database/content/default/data_mysql.sql;```
- Then uncompress the Default File Data tar.gz file from: ```tar -vzxf ./share/data/data.tar.gz;```
- Then finally run permissions assignment the script from: ```./bin/shell/modfix.sh;```

2.1 Install Default Content Database Data and Image File Content into a SQLite Database
- Then load the SQLite Default Data SQL file from: ```sqlite3 var/site/db/site.db < ./update/database/content/default/data_sqlite.sql;```
- Then uncompress the Default File Data tar.gz file from: ```tar -vzxf ./share/data/data.tar.gz;```
- Then finally run permissions assignment the script from: ```./bin/shell/modfix.sh;```

2.1 Install Default Content Database Data and Image File Content into a PostgreSQL Database
- Then load the PostgreSQL Default Data SQL file from: ```psql -v ON_ERROR_STOP=1 databaseName -f ./update/database/content/default/data_postgresql.sql```
- Then uncompress the Default File Data tar.gz file from: ```tar -vzxf ./share/data/data.tar.gz;```
- Then finally run permissions assignment the script from: ```./bin/shell/modfix.sh;```
- Set `DatabaseImplementation=postgresql`; give the port inside `Server` (for example `Server=127.0.0.1 port=5432`).

Note for SQLite: the site never creates its database file. If the file named by `DatabaseSQLitePath` and `DatabaseSQLiteFile` is missing, the site answers "Database not available" and logs the path. Create the database with `sqlite3` as above, or set `DatabaseSQLiteCreate=enabled` only while installing.

3. Update settings files

Update settings file ```settings/override/site.ini.append.php``` as needed to include the default settings customized to your own needs.

- Update site name, domain hostnames for user and admin websites, default design, database name and database connection username and password settings all in the site.ini in settings/override/site.ini.append.php

4. Configure .htacesss or Web Server Mod_Rewrite Rules

This will direct all trafic by hostname match to index.php or index_admin.php as needed.

A reference file for the required configuration is available in file, ```.htaccess_example```.

4.1 Add your user website domain name (escape periods for syntax match) to the provided .htaccess file configuration.

4.2 Add your admin website domain name (escape periods for syntax match) to the provided .htaccess file configuration.

4.3 Add your IPv4 address (escape periods for syntax match) to the provided .htaccess file configuration.

5. Run shell script to set permissions for webserver to own the user and group and have file permissions of 775. Run shell script, ```./bin/shell/modfix.sh;```

6. Initialize the application in your web browser. We recommend loading the admin site first but it doesn't matter much.

# Default Admin Account in Exponential Basic

- Username: 'admin'
- Password: 'publish'

## Example usage of user login view

- Example usage via web browser using eZ User URL: https://basic.demo.exponential.earth/user/login
- Example usage via web browser using eZ Admin URL: https://admin.basic.demo.exponential.earth/user/login

Note: Your work is now done. Enjoy the free software and a healthy snack. :)

Up next default content creation in the admin for your first visitor to see!

# Troubleshooting

These are the most common “fresh install does not look right” issues and how to fix them without having to debug the kernel.

## Front page is empty or shows “no content”

The default `IndexPage` may point to an empty content node. Override it in `settings/override/site.ini.append` or `settings/override/site.ini.append.php`:

```ini
[SiteSettings]
IndexPage=/article/frontpage/1/
DefaultPage=/article/frontpage/1/
```

Then run `./clear` and reload the site.

## Images or thumbnails are missing / broken

1. Make sure the image-variation directory exists and is writable by the web server:
   ```bash
   mkdir -p var/site/storage/ezimagecatalogue/variations/
   chmod -R 777 var/site/storage/ezimagecatalogue/variations/
   ```
   You can also re-run `./bin/shell/modfix.sh` to reset ownership and permissions.

2. Make sure the source images from the `share/data/data.tar.gz` archive were extracted into `var/site/storage/`.

3. Clear the cache (`./clear`) after fixing permissions so the image catalogue rebuilds the thumbnail list.

## Image variations are regenerated on every request (slow / empty `eZImageCatalogue_ImageVariation` table)

The `eZImageVariation::store()` method previously checked for an existing row with `$db->query( "SELECT ..." )` and tested the result against `false`. A `SELECT` returns a result object, not `false`, so the `INSERT` never ran and the table stayed empty.

This is fixed in the current source tree in `kernel/ezimagecatalogue/classes/ezimagevariation.php`. `store()` now uses `array_query()` and only inserts when no matching row is found. If you are upgrading from an earlier checkout and your image-variation table is empty, deploy that class change, clear the cache, and reload a page that displays images. The table will be populated as thumbnails are generated.

## Database / 500 errors after install

1. Check `var/log/error.log` for the exact error.
2. Verify `settings/override/site.ini.append` contains the correct `Database`, `User`, `Password`, `Server`, `Port`, and `DatabaseImplementation` for your environment. For MySQL/MariaDB, `Server=localhost` connects through the socket (`MySQLSocket`); use `Server=127.0.0.1` with `Port` for TCP.
3. Run `./clear` after any INI, class, or template change.
4. If you add or rename classes, regenerate autoloads with `php bin/shell/php/ezpgenerateautoloads.php -k` (or your local alias).

## Tests

Run the kernel tests with `vendor/bin/phpunit` after `composer install`. They use SQLite by default and can run against a throwaway MySQL/MariaDB or PostgreSQL database; see [tests/README.md](tests/README.md).

## Admin or user site does not load at the expected hostname

The `.htaccess` file (or your vhost config) must route the user hostname to `index.php` and the admin hostname to `index_admin.php`. See `.htaccess_example` and replace the example domains with your own. If you use Apache, make sure `mod_rewrite` is enabled and `AllowOverride` permits `.htaccess` rules.

## Anonymous install and upgrade reports

The install and upgrade commands (`bin/shell/ezinstaller.sh`, `ezupgradedatabase.php`, `ezupgradepasswords.php`) send
two small anonymous reports to install.exponential.earth: that a run started and how it ended, with a random run id,
the version, PHP and database type. No host, path or user data. Off with `--no-telemetry`, `EXP_SETUP_TELEMETRY=0`
or `DO_NOT_TRACK=1`. [documentation/TELEMETRY.md](documentation/TELEMETRY.md) lists exactly what is sent.

# Documentation

Further documentation can be read from the [documentation](https://github.com/se7enxweb/exponentialbasic/tree/master/documentation) directory [Project README](https://github.com/se7enxweb/exponentialbasic/tree/master/documentation/PROJECT.md).

More information can be found at our [project website](https://basic.exponential.earth)

## Clustering and high availability

Running Exponential Basic on more than one server (load balancers, SQLite with Litestream, shared files over NFS,
MySQL/MariaDB and PostgreSQL clusters, deployment, operations and disaster recovery) is documented in
[documentation/clustering](documentation/clustering/README.md).

Older documentation on the core of our framework design fundamentals should be studied at the [Older v2 Era Documentation @ Wayback Machine](http://web.archive.org/web/20060901154601/http://doc22.ez.no/)

This includes the following key documentation (from the above doc link archive):

- [Exponential Basic 2.2 User Manuals](http://web.archive.org/web/20060901154506/http://doc22.ez.no/article/archive/2/index.html)

- [Exponential Basic 2.2 Admin Manuals](http://web.archive.org/web/20060901154627/http://doc22.ez.no/article/archive/4/index.html)

- [Exponential Basic 2.2 Designer Manuals](http://web.archive.org/web/20060901154703/http://doc22.ez.no/article/archive/5/index.html)

- [Exponential Basic 2.2 PHP Class Reference Documentation](http://web.archive.org/web/20060901154614/http://doc22.ez.no/class_ref/doc/view/)


## Features

Exponential Basic provides a feature rich cms based website building platform that is ready to use upon it's quick installation setup.

- Webserver support: Any web server (Really) preferably one that supports a url rewriting module like Apache's mod_rewrite.

- PHP Support for PHP 7.4, 8.0, 8.1, 8.2, 8.3, 8.4, 8.5 and 8.6 (since 2.4.0.10)
- Passwords stored with bcrypt (`password_hash()`) since 2.4.0.10; see [documentation/passwords](documentation/passwords/README.md)
- Built on the `se7enxweb/expcomponents-*` packages (since 2.4.0.10), 7x's maintained fork of the Zeta Components

- Database Support for MySQL, MariaDB (via the MySQL Driver) PostgreSQL, SQLite, Informix and More through plugin based system.

- Simple application kernel design. Easy to learn and change.

- Module based kernel application functionality. Extendable by default (Settings based).

- Exponential Basic version 2 Kernel Transformed into Exponential 3 Kernel in Directory Structure and Storage of Code. This was then transformed into a hybrid of Exponential 2.4.0.0 kernel and Exponential 6 kernel sub system classes forming Exponential v2.4.0.1 our second version.

- Exponential Basic supports specific overridable INI File configuration settings. Try it today and load your database and other minor customizations isolated and overriding thr dedault settings in new file ```settings/override/site.ini.php```.

- Exponential Basic supports a rather larger amount of customizable settings organized into groups or blocks which can completely change the display and configuration of your Exponential Basic website. Use INI settings overrides (described above) to completely customized Exponential Basic in hundreds of different ways. 
   - One configuration many users do is to define a global default section across all module settings blocks DefaultSection settings values to make EB display a single design frame.php for all functions of a user facing website unique to your own website requirements. 
   - Today we recommend starting with the ```ecommerce``` design for your default section (configured in the admin under ezsitemanager / sections). 
      - In the future we will release a customized example ini settings file which clearly documents these changes for you to use as a basis for your own custom settings override:  ```settings/override/site.ini.php```.
      - We will also document briefly the instructions for the steps to use this example settings and the admin steps required to activate a design in a new section + design + language configuration.

- Administration that makes creating content quick and simple.

- User side provides full functionality to create content through existing module views. This helps your users engage with your site.

- Exponential (Basic) is one of the very oldest CMS Projects under the GPL with over 20 years of history. It stands as the leader in cms design throughout this time, leaving others to refactor their own solutions while Exponential Basic Developers just keep developing solutions with little need to refactor.

- Exponential Basic is Free Software! We respect your freedoms. Try our software and join our community.

- Support / Discussion Forums available on [Share Exponential! Forums for Exponential Basic](https://share.exponential.earth/forums/ez-publish-basic)

- Heavily tested software that is supported. If you find an issue we will fix it promptly. [Report your issues](https://github.com/se7enxweb/exponentialbasic/issues) with the software today!

- Refactored kernel provides for future expansion to begin to provide support for even more extension based functionality.
-- Autoloadable functionality within a plugin known as an extension
-- Extensions could contain designs/settings/classes/modules/sql/doc/bin/etc.
-- Extensions could be loaded based on settings based whitelist array of extension names.

- eZ is a web based application suite. It delivers functionality ranging from publishing, web logs and diaries, through web shop functionality like shopping carts and wishlists and forums to intranet functions like contact handling and bug reporting.

- The software uses caching and other optimization techniques to speed up page serving. It handles users, user preferences and user tracking through a user database and both cookie-based and non-bookie sessions.

- It supports statistics for page views, links to followed and banner ads, both images and HTML with presentation logic.

- The package lends itself to customization, from changing the look and feel by changing templates, localizing the languages and other internationalization issues to add new functionality.

- The target audience for eZ is e-commerce, ASP (Application Service Providers), BSP (Business Service Providers), news publishing, intranets, bug reporting, content management, discussion boards, FAQ and knowledge handling, file and image management, group ware, calendaring, polls, todo lists, appointments as well as personal web sites.

- Advertising with statistics
- Article Publication and Management
- Bug handling and reporting
- Calendar functionality for creating appointments and events
- Contact handling for keeping track of people and businesses
- File manager for keeping track of uploaded files
- Moderated forums for discussions
- Image manager for keeping track of uploaded images
- Link manager which is used to categorize links
- News Feeding, fetch news and headlines from other sites and to incorporate in your own
- Poll module for creating user polls.
- Session module for keeping track of users and their preferences
- Statistics module for information about page views and visitors
- To-do module for assigning tasks to people
- Trade module which is an online shop, with shopping cart and Wish list
- User management for registering users, giving access to different groups to different parts of the site


Learn more about Exponential Basic features in detail. Study our documentation, [FEATURES.md](documentation/FEATURES.md).

## Software Features Roadmap

Learn more about Exponential Basic features roadmap in detail. Study our documentation, [ROADMAP.md](documentation/ROADMAP.md).

## PHP Compatability

For the latest information about the development of php 8 compatibility read our documentation, [COMPATIBILITY.md](documentation/COMPATIBILITY.md) - Exponential Basic Module Compatibility with PHP8.x. 

## Module Documentation

For the latest detailed list of views in Exponential Basic read our documentation, [MODULES.md](documentation/MODULES.md).

## Contributions

We are currently seeking others with Exponential 2 code improvements to share them with our project to grow the default installation feature set even further.

### Community Exponential 2 Modules

The worldwide eZ community on the internet likely holds old copies of custom modules. Some community members may be willing to contribute their modules for inclusion in Exponential Basic.

## How to Contribute

We welcome contributions from the community! To get involved:

1. Fork the repository. 
2. Create a new branch for your feature or bugfix. 
3. Submit a pull request.

We welcome you to create new code not just bugfix existing code:

1. You could contribute a new module providing additional desired features of any kind.
2. You could add new template system support for additional templating engines like smarty or twig.
3. You could add new database driver support for additional database server implementations as needed or desired. Note: they are very simple in design currently and quick to get working; 7x just added SQLite Database Support in the latest GitHub version (v2.4.0.1; unreleased officially) 
4. You could help extend the kernel to support cleaner features like settings based debug output by type. We are working on this in the near future.
5. You could help extend the language translation files to support more complete translation of all language file strings and phrases. Also you could provide new translations in new languages based on eng_US (the new default for 2.4.0.1).
7. You could help extend the library of site designs by providing a new design folder implementation. 7x just did this in providing the ecommerce design and related module templates design + templates based on eng_US language for strings in v2.4.0.1. It's very simple to create a custom design and share it.
 
Try today for starters. Become a Exponential Contributor and Share your work with everyone.

Check out the Contributing Guidelines for more details.

---

Developed with ❤️ by 7x. The company driving Exponential Basic development in 2026 and beyond.
