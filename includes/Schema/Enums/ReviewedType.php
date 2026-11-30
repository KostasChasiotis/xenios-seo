<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Enums;

enum ReviewedType: string
{
    case Book = 'Book';
    case Course = 'Course';
    case CreativeWorkSeason = 'CreativeWorkSeason';
    case CreativeWorkSeries = 'CreativeWorkSeries';
    case Episode = 'Episode';
    case Event = 'Event';
    case Game = 'Game';
    case HowTo = 'HowTo';
    case LocalBusiness = 'LocalBusiness';
    case MediaObject = 'MediaObject';
    case Movie = 'Movie';
    case MusicPlaylist = 'MusicPlaylist';
    case MusicRecording = 'MusicRecording';
    case Organization = 'Organization';
    case Product = 'Product';
    case Recipe = 'Recipe';
    case SoftwareApplication = 'SoftwareApplication';
    case Restaurant = 'Restaurant';
    case Hotel = 'Hotel';
    case LodgingBusiness = 'LodgingBusiness';
    case TravelAgency = 'TravelAgency';
}
