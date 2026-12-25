<?php

namespace App\Domains\Comment\Private\Repositories;

use App\Domains\Comment\Private\Models\Comment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CommentRepository
{
    public function listByTarget(string $entityType, int $entityId, int $page = 1, int $perPage = 20, bool $withChildren = false): LengthAwarePaginator
    {
        $query = Comment::query()
            ->where('commentable_type', $entityType)
            ->where('commentable_id', $entityId)
            ->whereNull('parent_comment_id')
            ->orderByDesc('created_at');

        if ($withChildren) {
            $query->with(['children' => function($q) {
                $q->orderBy('created_at', 'asc');
            }]);
        }

        return $query->paginate(perPage: $perPage, page: $page);
    }


    /**
     * Bulk: determine for each target if there exists at least one root comment that has no
     * replies authored by any user in $authorIds. Returns [entityId => bool].
     */
    public function hasUnrepliedRootsByAuthors(string $entityType, array $entityIds, array $authorIds): array
    {
        if (empty($entityIds) || empty($authorIds)) {
            // If no authors, then every root is unreplied-by-authors; we only care if there exists at least one root.
            // Fall back to: has any root comments at all.
            if (empty($entityIds)) {
                return [];
            }
            $counts = Comment::query()
                ->selectRaw('commentable_id as id, COUNT(*) as cnt')
                ->where('commentable_type', $entityType)
                ->whereNull('parent_comment_id')
                ->whereIn('commentable_id', $entityIds)
                ->groupBy('commentable_id')
                ->get();
            $out = [];
            foreach ($counts as $r) {
                $out[(int)$r->id] = ((int)$r->cnt) > 0;
            }
            return $out;
        }

        // Strategy: left join replies from authors onto roots; roots with no such replies are candidates.
        // Use the query builder to avoid model global scopes interfering with aliases.
        $rows = DB::table('comments as roots')
            ->leftJoin('comments as replies', function ($join) use ($authorIds) {
                $join->on('replies.parent_comment_id', '=', 'roots.id')
                    ->whereIn('replies.author_id', $authorIds);
            })
            ->where('roots.commentable_type', $entityType)
            ->whereNull('roots.parent_comment_id')
            ->whereIn('roots.commentable_id', $entityIds)
            ->groupBy('roots.commentable_id')
            ->selectRaw('roots.commentable_id as id, COUNT(CASE WHEN replies.id IS NULL THEN 1 END) as unmatched_roots')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r->id] = ((int)$r->unmatched_roots) > 0;
        }
        return $out;
    }

    /**
     * Efficiently count root comments for a given target without loading items.
     */
    public function countByTarget(string $entityType, array $entityIds, bool $isRoot=false, ?int $authorId = null): array
    {
        $rows = Comment::query()
            ->where('commentable_type', $entityType)
            ->whereIn('commentable_id', $entityIds)
            ->when($isRoot, fn($q) => $q->whereNull('parent_comment_id'))
            ->when($authorId, fn($q) => $q->where('author_id', $authorId))
            ->groupBy('commentable_id')
            ->selectRaw('commentable_id as id, COUNT(*) as cnt')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r->id] = (int)$r->cnt;
        }
        return $out;  
    }

    public function countByTargetAndAuthor(string $entityType, int $authorId, bool $isRoot=false): int
    {
        // We need the DISTINCT number of targets (e.g., chapters) where this author has at least one root comment
        return Comment::query()
            ->where('commentable_type', $entityType)
            ->where('author_id', $authorId)
            ->when($isRoot, fn($q) => $q->whereNull('parent_comment_id'))
            ->distinct('commentable_id')
            ->count('commentable_id');
    }

    public function create(string $entityType, int $entityId, int $authorId, string $body, ?int $parentCommentId = null): Comment
    {
        return Comment::query()->create([
            'commentable_type' => $entityType,
            'commentable_id'   => $entityId,
            'author_id'        => $authorId,
            'body'             => $body,
            'parent_comment_id' => $parentCommentId,
        ]);
    }

    public function getById(int $commentId, bool $withChildren = false): Comment
    {
        $query = Comment::query();
        if ($withChildren) {
            $query->with(['children' => function($q) {
                $q->orderBy('created_at', 'asc');
            }]);
        }
        return $query->findOrFail($commentId);
    }

    /**
     * Hard delete a comment and its direct children.
     * Returns number of deleted rows.
     */
    public function deleteWithChildren(int $commentId): int
    {
        return Comment::query()
            ->whereKey($commentId)
            ->orWhere('parent_comment_id', $commentId)
            ->forceDelete();
    }

    /**
     * Update the body of a comment and persist changes.
     */
    public function updateBody(int $commentId, string $body): Comment
    {
        $comment = $this->getById($commentId);
        $comment->body = $body;
        $comment->save();
        return $comment;
    }

    /**
     * Check if a given user already has a root comment on the specified target.
     */
    public function userHasRoot(string $entityType, int $entityId, int $userId): bool
    {
        return Comment::query()
            ->where('commentable_type', $entityType)
            ->where('commentable_id', $entityId)
            ->whereNull('parent_comment_id')
            ->where('author_id', $userId)
            ->exists();
    }

    /**
     * Live root comments of a target, oldest first, with only id and author_id loaded.
     *
     * @return Collection<int, Comment>
     */
    public function getRootsByTarget(string $entityType, int $entityId): Collection
    {
        return Comment::query()
            ->where('commentable_type', $entityType)
            ->where('commentable_id', $entityId)
            ->whereNull('parent_comment_id')
            ->orderBy('id')
            ->get(['id', 'author_id']);
    }

    /**
     * Soft delete all comments (roots and replies) for a given target.
     * Returns affected rows count.
     */
    public function deleteByTarget(string $entityType, int $entityId): int
    {
        return Comment::query()
            ->where('commentable_type', $entityType)
            ->where('commentable_id', $entityId)
            ->forceDelete();
    }

    /**
     * Set author_id to null for all comments authored by the given user.
     * Returns affected rows count.
     */
    public function nullifyAuthor(int $userId): int
    {
        return Comment::query()
            ->where('author_id', $userId)
            ->update(['author_id' => null]);
    }

    /**
     * Soft-delete all comments authored by the given user.
     */
    public function softDeleteByAuthor(int $userId): int
    {
        return Comment::query()
            ->where('author_id', $userId)
            ->delete();
    }

    /**
     * Restore all soft-deleted comments authored by the given user.
     */
    public function restoreByAuthor(int $userId): int
    {
        return Comment::withTrashed()
            ->where('author_id', $userId)
            ->restore();
    }

    /**
     * Get all entity IDs where the author has at least one root comment.
     * @return array<int> List of entity IDs
     */
    public function getEntityIdsWithRootCommentsByAuthor(string $entityType, int $authorId): array
    {
        return Comment::query()
            ->where('commentable_type', $entityType)
            ->where('author_id', $authorId)
            ->whereNull('parent_comment_id')
            ->distinct()
            ->pluck('commentable_id')
            ->map(fn($id) => (int) $id)
            ->all();
    }

    /**
     * Get root comments by author for specific entities.
     * @return array<int, Comment> [entityId => Comment]
     */
    public function getRootCommentsByAuthorAndEntities(string $entityType, int $authorId, array $entityIds): array
    {
        if (empty($entityIds)) {
            return [];
        }

        $comments = Comment::query()
            ->where('commentable_type', $entityType)
            ->where('author_id', $authorId)
            ->whereNull('parent_comment_id')
            ->whereIn('commentable_id', $entityIds)
            ->get();

        $result = [];
        foreach ($comments as $comment) {
            $result[(int) $comment->commentable_id] = $comment;
        }
        return $result;
    }

    /**
     * A member's comments per entity and day, soft-deleted excluded.
     * @return array<int, array{entity_id: int, day: string, roots: int, total: int}> ascending by day
     */
    public function getDailyCountsByAuthor(string $entityType, int $authorId): array
    {
        return Comment::query()
            ->where('commentable_type', $entityType)
            ->where('author_id', $authorId)
            ->selectRaw('commentable_id, DATE(created_at) as day, COUNT(*) as total, SUM(CASE WHEN parent_comment_id IS NULL THEN 1 ELSE 0 END) as roots')
            ->groupBy('commentable_id', 'day')
            ->orderBy('day')
            ->orderBy('commentable_id')
            ->toBase()
            ->get()
            ->map(fn ($row) => [
                'entity_id' => (int) $row->commentable_id,
                'day' => (string) $row->day,
                'roots' => (int) $row->roots,
                'total' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * Root comments per day on the given entities by a known author other than $excludedAuthorId,
     * soft-deleted excluded.
     * @param int[] $entityIds
     * @return array<string, int> day => count, ascending
     */
    public function getDailyRootCountsOn(string $entityType, array $entityIds, int $excludedAuthorId): array
    {
        if ($entityIds === []) {
            return [];
        }

        return Comment::query()
            ->where('commentable_type', $entityType)
            ->whereIn('commentable_id', $entityIds)
            ->whereNull('parent_comment_id')
            ->whereNotNull('author_id')
            ->where('author_id', '!=', $excludedAuthorId)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day')
            ->map(fn ($total) => (int) $total)
            ->all();
    }
}
