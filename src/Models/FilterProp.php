<?php

namespace Restruct\SilverStripe\FilterableArchive;

use Override;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBVarchar;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;
use SilverStripe\View\Parsers\URLSegmentFilter;

/**
 *
 **/
class FilterProp extends DataObject
{
    private static $table_name = 'FilterProp';

    /**
     * Creation order, so categories and tags are listed in the order they were added: in the
     * holder's CMS grids (which have no sort header) and the front-end filter dropdowns. Without it the order was whatever the database returned: ID order on MySQL /
     * MariaDB by habit only, and on PostgreSQL an edited row can move to the end.
     */
    private static $default_sort = '"ID" ASC';

    private static $db = [
        'Title'      => DBVarchar::class . '(255)',
        'URLSegment' => DBVarchar::class . '(255)',
    ];

    private static $has_one = [
        "CatHolderPage" => SiteTree::class,
        "TagHolderPage" => SiteTree::class,
    ];

    private static $belongs_to = [
        'CatItems' => FilterPropRelation::class.'.Category',
        'TagItems' => FilterPropRelation::class.'.Tag',
    ];

    public function Items()
    {
        $itemIDs = FilterPropRelation::get()
            ->filter(($this->CatHolderPageID ? 'CategoryID' : 'TagID'), $this->ID)
            ->column('ItemID');
        return SiteTree::get()->filter('ID', count($itemIDs) ? $itemIDs : -1);
    }

    #[Override]
    protected function onBeforeWrite()
    {
        parent::onBeforeWrite();
        if ( $this->Title ) {
            $filter = URLSegmentFilter::create();
            $this->URLSegment = $filter->filter($this->Title);
        }
    }

    /**
     * Returns a relative URL for the cat/tag/prop link
     *
     * @return string URL
     **/
    public function getLink($relSegment=null)
    {
        $HolderPage = null;
        if ($this->CatHolderPageID) {
            $HolderPage = $this->CatHolderPage();
            $relSegment = 'cat';
        } elseif ($this->TagHolderPageID) {
            $HolderPage = $this->TagHolderPage();
            $relSegment = 'tag';
        }

        if($HolderPage) {
            $link = $HolderPage->Link();
            return $link . (strpos((string) $link, '?') ? '&' : '?') . sprintf('%s=%s', $relSegment, $this->URLSegment);
        }

        return null;
    }

    /**
     * The permission that stands in for the holder where no holder is known: access to the CMS
     * pages section, where categories and tags are edited (on the holder, and on its items).
     */
    private static $cms_permission_code = 'CMS_ACCESS_CMSMain';

    /**
     * The holder page this category or tag belongs to (CatHolderPage for a category,
     * TagHolderPage for a tag), or null when it has none.
     *
     * @return SiteTree|null
     */
    public function getHolderPage()
    {
        if ($this->CatHolderPageID) {
            $holder = $this->CatHolderPage();
        } elseif ($this->TagHolderPageID) {
            $holder = $this->TagHolderPage();
        } else {
            return null;
        }

        # A has_one to a deleted page returns an empty, unsaved record: treat it as no holder
        return ($holder && $holder->exists()) ? $holder : null;
    }

    /**
     * Without a holder, only CMS users may act on a category or tag.
     */
    protected function hasCmsAccess($member): bool
    {
        return (bool) Permission::checkMember($member, static::config()->get('cms_permission_code'));
    }

    /**
     * May the member add a category or tag? With a holder known (passed as $context['Parent'],
     * as for SiteTree::canCreate(), or set on this record), that needs edit rights on the holder;
     * without one, CMS access. Extensions decide first, as in core.
     *
     * @param \SilverStripe\Security\Member|null $member null = the current user
     * @param array $context ['Parent' => holder page] when known
     * @return boolean
     */
    #[Override]
    public function canCreate($member = null, $context = [])
    {
        $member = $member ?: Security::getCurrentUser();
        $extended = $this->extendedCan(__FUNCTION__, $member, $context);
        if ( $extended !== null ) {
            return $extended;
        }

        $holder = $context['Parent'] ?? $this->getHolderPage();
        if ($holder) {
            return (bool) $holder->canEdit($member);
        }

        return $this->hasCmsAccess($member);
    }

    /**
     * A category or tag is as visible as its holder page. Without a holder it is shown nowhere,
     * so only CMS users may view it.
     *
     * @return boolean
     */
    #[Override]
    public function canView($member = null, $context = [])
    {
        $member = $member ?: Security::getCurrentUser();
        $extended = $this->extendedCan(__FUNCTION__, $member, $context);
        if ( $extended !== null ) {
            return $extended;
        }

        $holder = $this->getHolderPage();
        if ($holder) {
            return (bool) $holder->canView($member);
        }

        return $this->hasCmsAccess($member);
    }

    /**
     * Editing a category or tag is editing its holder page (it is managed on the holder).
     *
     * @return boolean
     */
    #[Override]
    public function canEdit($member = null, $context = [])
    {
        $member = $member ?: Security::getCurrentUser();
        $extended = $this->extendedCan(__FUNCTION__, $member, $context);
        if ( $extended !== null ) {
            return $extended;
        }

        $holder = $this->getHolderPage();
        if ($holder) {
            return (bool) $holder->canEdit($member);
        }

        return $this->hasCmsAccess($member);
    }

    /**
     * Deleting a category or tag needs edit rights on its holder page, as editing does.
     *
     * @return boolean
     */
    #[Override]
    public function canDelete($member = null, $context = [])
    {
        $member = $member ?: Security::getCurrentUser();
        $extended = $this->extendedCan(__FUNCTION__, $member, $context);
        if ( $extended !== null ) {
            return $extended;
        }

        $holder = $this->getHolderPage();
        if ($holder) {
            return (bool) $holder->canEdit($member);
        }

        return $this->hasCmsAccess($member);
    }
}
