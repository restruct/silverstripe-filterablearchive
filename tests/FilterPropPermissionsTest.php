<?php

namespace Restruct\SilverStripe\FilterableArchive\Tests;

use Restruct\SilverStripe\FilterableArchive\Extensions\HolderControllerExtension;
use Restruct\SilverStripe\FilterableArchive\Extensions\HolderExtension;
use Restruct\SilverStripe\FilterableArchive\Extensions\ItemExtension;
use Restruct\SilverStripe\FilterableArchive\FilterProp;
use Restruct\SilverStripe\FilterableArchive\Tests\Stub\FAFilterPropVeto;
use Restruct\SilverStripe\FilterableArchive\Tests\Stub\FAHolder;
use Restruct\SilverStripe\FilterableArchive\Tests\Stub\FAHolderController;
use Restruct\SilverStripe\FilterableArchive\Tests\Stub\FAItem;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;
use SilverStripe\TagField\TagField;

/**
 * FilterProp's permissions follow the holder page it belongs to (#3): viewing a category or tag
 * needs view rights on its holder; editing, deleting and creating one needs edit rights on it.
 * Creating one without a known holder needs CMS (pages) access.
 *
 * Compatibility note: runs under PHPUnit 9 (Silverstripe 5) and PHPUnit 11 (Silverstripe 6);
 * no doc-comment metadata, no assertions removed after PHPUnit 9.
 */
class FilterPropPermissionsTest extends SapphireTest
{
    use BuildsArchive;

    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        FAHolder::class,
        FAItem::class,
    ];

    protected static $required_extensions = [
        FAHolder::class => [HolderExtension::class],
        FAHolderController::class => [HolderControllerExtension::class],
        FAItem::class => [ItemExtension::class],
        FilterProp::class => [FAFilterPropVeto::class],
    ];

    /** @var Member CMS access and named as an editor of the holder */
    protected $editor;

    /** @var Member CMS access, but not allowed to edit the holder */
    protected $author;

    protected function setUp(): void
    {
        parent::setUp();
        FAFilterPropVeto::$answer = null;

        # Two CMS users: one in the group the holder names as its editors, one outside it. The
        # holder is set to "only these groups may edit" so the difference is the holder's alone.
        # createMemberWithPermission() caches one member per permission code, so the second CMS
        # user is added to that member's group by hand
        $this->editor = $this->createMemberWithPermission('CMS_ACCESS_CMSMain');
        $this->author = Member::create(['Email' => 'author@example.com']);
        $this->author->write();
        $this->author->Groups()->add($this->editor->Groups()->first());
        $editors = Group::create(['Title' => 'Archive editors']);
        $editors->write();
        $editors->Members()->add($this->editor);

        $this->buildArchive(['CanEditType' => 'OnlyTheseUsers']);
        $this->holder->EditorGroups()->add($editors);

        Security::setCurrentUser(null);
    }

    protected function tearDown(): void
    {
        FAFilterPropVeto::$answer = null;
        parent::tearDown();
    }

    # ---------------------------------------------------------------- anonymous visitor

    public function testAnonymousVisitorCannotEditDeleteOrCreate()
    {
        foreach (['events', 'blue'] as $segment) {
            $prop = $this->props[$segment];
            $this->assertFalse($prop->canEdit(), "anonymous cannot edit $segment");
            $this->assertFalse($prop->canDelete(), "anonymous cannot delete $segment");
        }
        $this->assertFalse(FilterProp::singleton()->canCreate(), 'anonymous cannot create one without a holder');
        $this->assertFalse(
            FilterProp::singleton()->canCreate(null, ['Parent' => $this->holder]),
            'anonymous cannot create one on a holder'
        );
    }

    public function testAnonymousVisitorCannotViewOnAHolderTheyCannotView()
    {
        # Published, so it is the holder's own view setting that refuses, not its draft state
        $this->holder->CanViewType = 'LoggedInUsers';
        $this->holder->write();
        $this->holder->publishSingle();

        $this->assertFalse($this->props['events']->canView(), 'category of a members-only holder');
        $this->assertFalse($this->props['blue']->canView(), 'tag of a members-only holder');
    }

    public function testViewFollowsTheHolder()
    {
        # The holder is public (published, CanViewType Anyone): its categories and tags are as
        # visible as it is
        $this->holder->publishSingle();
        $this->assertTrue($this->holder->canView());
        $this->assertTrue($this->props['events']->canView());
        $this->assertTrue($this->props['blue']->canView());
    }

    public function testAnonymousVisitorCannotViewOneWithoutAHolder()
    {
        $orphan = FilterProp::create(['Title' => 'Orphan']);
        $orphan->write();

        $this->assertFalse($orphan->canView());
        $this->assertFalse($orphan->canEdit());
        $this->assertFalse($orphan->canDelete());
    }

    # ---------------------------------------------------------------- CMS users

    public function testEditorOfTheHolderMayDoEverything()
    {
        $this->assertTrue($this->holder->canEdit($this->editor), 'precondition: the editor may edit the holder');

        foreach (['events', 'blue'] as $segment) {
            $prop = $this->props[$segment];
            $this->assertTrue($prop->canView($this->editor), "view $segment");
            $this->assertTrue($prop->canEdit($this->editor), "edit $segment");
            $this->assertTrue($prop->canDelete($this->editor), "delete $segment");
        }
        $this->assertTrue(FilterProp::singleton()->canCreate($this->editor, ['Parent' => $this->holder]));
        $this->assertTrue(FilterProp::singleton()->canCreate($this->editor), 'CMS access is enough without a holder');

        # The current user is used when no member is passed, as in core
        Security::setCurrentUser($this->editor);
        $this->assertTrue($this->props['events']->canEdit());
    }

    public function testMemberWithoutHolderEditRightsCannotEditDeleteOrCreateOnIt()
    {
        $this->assertFalse($this->holder->canEdit($this->author), 'precondition: the author may not edit the holder');
        $this->holder->publishSingle();

        foreach (['events', 'blue'] as $segment) {
            $prop = $this->props[$segment];
            $this->assertTrue($prop->canView($this->author), "view $segment (the holder is public)");
            $this->assertFalse($prop->canEdit($this->author), "edit $segment");
            $this->assertFalse($prop->canDelete($this->author), "delete $segment");
        }
        $this->assertFalse(FilterProp::singleton()->canCreate($this->author, ['Parent' => $this->holder]));
    }

    public function testMemberWithoutCmsAccessCannotCreateWithoutAHolder()
    {
        $member = Member::create(['Email' => 'visitor@example.com']);
        $member->write();
        $this->assertFalse(Permission::checkMember($member, 'CMS_ACCESS_CMSMain'), 'precondition');

        $this->assertFalse(FilterProp::singleton()->canCreate($member));
    }

    # ---------------------------------------------------------------- extensions

    public function testAnExtensionStillDecidesFirst()
    {
        FAFilterPropVeto::$answer = false;
        $this->assertFalse($this->props['events']->canView($this->editor));
        $this->assertFalse($this->props['events']->canEdit($this->editor));
        $this->assertFalse($this->props['events']->canDelete($this->editor));
        $this->assertFalse(FilterProp::singleton()->canCreate($this->editor, ['Parent' => $this->holder]));

        FAFilterPropVeto::$answer = true;
        $this->assertTrue($this->props['events']->canEdit($this->author));
        $this->assertTrue($this->props['events']->canDelete($this->author));
        $this->assertTrue(FilterProp::singleton()->canCreate($this->author, ['Parent' => $this->holder]));
    }

    # ---------------------------------------------------------------- TagField create toggle

    public function testTagFieldsOfferCreatingOnlyWhenTheMemberMayCreate()
    {
        $item = $this->items['may2024'];

        Security::setCurrentUser($this->editor);
        foreach (['Categories', 'Tags'] as $name) {
            $field = $item->getCMSFields()->dataFieldByName($name);
            $this->assertInstanceOf(TagField::class, $field);
            $this->assertTrue($field->getCanCreate(), "an editor of the holder can create $name inline");
        }

        Security::setCurrentUser($this->author);
        foreach (['Categories', 'Tags'] as $name) {
            $field = $item->getCMSFields()->dataFieldByName($name);
            $this->assertInstanceOf(TagField::class, $field);
            $this->assertFalse($field->getCanCreate(), "a member who may not edit the holder cannot create $name");
        }

        # An extension that allows it wins, as for canCreate() itself
        FAFilterPropVeto::$answer = true;
        $this->assertTrue($item->getCMSFields()->dataFieldByName('Tags')->getCanCreate());
    }
}
