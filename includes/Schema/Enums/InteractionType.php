<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Enums;

enum InteractionType: string
{
    case WatchAction = 'https://schema.org/WatchAction';
    case LikeAction = 'https://schema.org/LikeAction';
    case CommentAction = 'https://schema.org/CommentAction';
    case ShareAction = 'https://schema.org/ShareAction';
    case FollowAction = 'https://schema.org/FollowAction';
    case WriteAction = 'https://schema.org/WriteAction';
    case BefriendAction = 'https://schema.org/BefriendAction';
}
