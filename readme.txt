This directoery contains the central implementation of
Moodle's Global Search Engine.

The Global Search Engine stores indexes about a huge quantity  
of information from within modules, block or resources stored 
by Moodle either in the database or the file system.

The administrator initialy indexes the existing content. Once this 
first initialization performed, the search engine maintains indexes
regularily, adding new entries, deleting obsolete one or updating
some that have changed.

Search will produce links for acceding the information in a similar
context as usually accessed, from the current user point of view.
Results filtering removes from results any link to information the
current user would not be allowed to acces on a straight situation.

Deployment
###########

The search engine is now part of Moodle core distribution.

Some extra libraries might be added for converting physical documents to text
so it can be indexed. Moodle CVS (entry contrib/patches/global_search_libraries)
provides packs for antiword and xpdf GPL libraries the search engine is ready for 
shockwave indexing, but will not provide Adobe Search converters that should be 
obtained at http://www.adobe.com/licensing/developer/

1. Go to the block administration panel and setup once the Global Search
block. This will initialize useful parameters for the global search engine.

2. Insert a new Global Search block somewhere in a course or top-level screen. 

3. Launch an empty search (you must be administrator).

4. Go to the statistics screen.

5. Activate indexation (indexersplash.php). Beware, if your Moodle has
a large amount of content, indexing process may be VERY LONG.

To search, go back to the search block and try a query.

Handled information for indexing
################################

In the actual state, the engine indexes the following information:

- assignment descriptions
- forum posts
- database records (using textual fields only)
- database comments
- glossary entries
- glossary comments on entries
- Moodle native resources
- physical MSWord files as resources (.doc)
- physical Powerpoint files as resources (.ppt)
- physical PDF files as resources 
- physical text files as resources (.txt)
- physical html files as resources (.htm and .html)
- physical xml files as resources (.xml)
- wiki pages
- chat sessions
- lesson pages

Some third party plugins are also searchable using the new Search API implementation

- Techproject

Extensions
##########

The reviewed search engine API allows: 

- indexing of blocks contents
- indexation of modules or blocks containing a complex information model
- securing the access to the results
- adding indexing handling for additional modules and plugins adding a php calibrated script
- adding physical filetype handling adding a php calibrated script

Global Search on NFS Mounted clusters
#####################################

This version contains a patched Lucene Zend implementation that allows using the Global Search engine in an NFS mounted shared volume for Web clustering. This implementation 
remains highly experimental and not all tests have been processed. Some changes may
occur in the SoftLockManager that was added to the Lucene engine.

Future extensions
#################

- Should be added more information to index such as forum and glossary attachements, 
  so will other standard module contents.
- extending the search capability to a mnet network information space by aggregating remote search responses.

=============== 2021032300 (X.X.0003) :

Search documents model : the global search engine now resolves the document wrapper of each searchable plugin in <component>\local\search\document_wrapper (engine types in local_search\document\<name>_document_wrapper) instead of the legacy search_document.php files. Access checks, indexing, update, deletion and result display use the same resolver. Fixes data and course wrappers signatures and namespaces, book wrapper import, assign submission document import, and the base make_link() static property access. Physical file indexing handlers are read from classes/document.

=============== 2021032300 (X.X.0004) :

Core document types aligned with the local_search\document layout (one class per file): forum, glossary, label, lesson, page, scorm, user and wiki are split into <type>_document_wrapper and <type>_*_document classes extending local_search\document. Resource wrapper namespace and imports fixed. Scorm documents were linking through the resource wrapper.

=============== 2021032300 (X.X.0005) :

Label search documents : the label intro is now indexed with the name, the useless mod/resource/lib.php include is removed, the access check reads the course module with a valid record query, ignores missing records and honors the course module visibility of the searching user. Missing course modules no more break indexing.

=============== 2026111700 (X.X.0006) :

Security : cron.php and searchcron.php now require site administration rights, the query string and document titles are escaped in templates, local/search:query is now enforced (read capability, also granted to guests), the session based search cache is removed and technical statistics are restricted to administrators. Moodle upgrade is required.

Incremental indexing : additions and updates now compare the document type (not the table name) with a bound parameter, the last run date is correctly read, Lucene exceptions are caught, a document that cannot be rebuilt is no more lost and the one second delay per deletion is removed.

Search results : malformed queries are reported instead of crashing the page, pagination only counts accessible results, stale index entries are rejected, and the course access follows the standard Moodle rules. All document wrappers have rewritten access checks based on the course module visibility of the searching user, fixing fatal errors and wrong accept or deny decisions (forum groups and private replies, chat, data, glossary comments, book chapters, lesson, wiki, page, resource, scorm, user profiles).

Indexing (a complete reindexing is required) : a single \local_search\indexer class replaces add.php, update.php and delete.php, with a writing lock, per document error handling and an index optimization. Lucene usage is fixed for PHP 8 (field values stored as strings, index kept open, digits indexed by the UTF-8 analyzer at indexing and query time). Page, resource, scorm, assign, forum, chat, wiki, glossary, data, book, lesson and user document wrappers are fixed. Memory use and speed of indexing are improved. make_index.php --reset really rebuilds the index.

=============== 2026111700 (X.X.0007) :

Runtime errors found while indexing (a complete reindexing is required) : undefined variables in the user documents, course teachers and graders, and the htm and odt converters. The docx converter now runs its own command, the ppt converter respects the size limit. Fatal errors fixed in the blog entry access check, and when the search is disabled (print_error). The unused search_escape_string() function is removed. Fatal error fixed when the results contain an assignment, and the date of chat results is now correct.

=============== 2026111700 (X.X.0008) :

Coding style: the PSR12 operator spacing rules are now disabled at the top of the PHP files, as string concatenations are
written without spaces. No functional change.
Coding style: the header docblock of the PHP files is now followed by a single blank line.
Coding style: useless MOODLE_INTERNAL checks are removed from the PHP files that only declare a class.
Coding style: MOODLE_INTERNAL checks are added or moved before the first instruction of the included PHP files.

=============== 2026111700 (X.X.0009) :

Coding style: phpcs and phpmd fixes (docblocks, short arrays, language strings order, unused variables...). No
functional change.

=============== 2026111700 (X.X.0010) :

Coding style: multi-line calls, class braces, control structures and switch cases now follow the PSR12 rules. No
functional change.
